<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\Http\Requests\Admin\BulkOutboundOrders\CreateAddtionPriceRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\EditTrackingRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\GetBoxPageDataRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\GetLastPrintedAtRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\IndexRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\PrintPickListRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\PrintSubBoxListRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\ShowRequest;
use App\Jobs\Kafka\AdminBulkOutboundOrderGetLabels;
use App\Jobs\Kafka\AdminBulkOutboundOrderPrintLabels;
use App\PackingMaterial;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\BulkOutboundOrdersExcelWriter;
use App\Services\AsyncTask\ExcelWriter\ClientWarehouseEntryExcelWriter;
use App\Services\BackendTask\BTaskAdminBulkOutboundOrderGetLabels;
use App\Services\BackendTask\BTaskAdminBulkOutboundOrdersDelete;
use App\Services\BackendTask\BTaskAdminBulkOutboundOrderPrintLabels;
use App\Services\ExcelWriter\BulkOutboundOrderWriter;
use App\Services\Lock\SimpleRoughLock;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Services\WeChatService;
use App\Traits\ImagesToPdf;
use App\WxUser;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\BackendTask;
use App\Http\Requests\Admin\BulkOutboundOrders\ParcelImgArchiveRequest;
use App\Models\WarehousesStorageCommoditiesBacklog;
use Illuminate\Http\JsonResponse;
use Illuminate\Contracts\Container\BindingResolutionException;

class BulkOutboundOrdersController extends BaseController
{
    use ImagesToPdf;

    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    protected function dealCommonQueries(Request $request, array $search, bool $isQueryWarehouse)
    {
        $warehouseId    = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $queryDateRange = $request->input('queryDateRange');
        $state    = $request->input('search-equals-state'); //为了是否删除的筛选, 其他的筛选在 ChainQuerySearch 做了
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $multiOrderIdOrTrackingNo = $request->input('multiOrderIdOrTrackingNo');

        $searchOpLimits = [
            'multiEquals' => ['orderId'],
            'relatesMultiEquals' => ['boxes|tracking_no'],
        ];
        $query = $this->chainQueryFromSearch(BulkOutboundOrder::query(), $search, $searchOpLimits)
            ->where('is_mws', false);

        if ($isQueryWarehouse) {
            $query->where('warehouse_id', $warehouseId);
        }

        if ($state) {
            if ($state == 'deleted') {
                $query->onlyTrashed();
            }
        } else {
            $query->withTrashed();
        }

        if ($multiSkuOrBarCode) {
            $query->whereHas(
                'items.commodity',
                function ($q) use ($multiSkuOrBarCode) {
                    $querySkus = explode(',', $multiSkuOrBarCode);
                    if (count($querySkus) > 1) {
                        $q->whereIn('SKU', $querySkus)->orWhereIn('barCode', $querySkus);
                    } else {
                        $qSku = array_pop($querySkus);
                        $q->where('SKU', 'like', '%' . $qSku . '%')->orWhere('barCode', 'like', '%' . $qSku . '%');
                    }
                }
            );
        }

        if ($multiOrderIdOrTrackingNo) {
            $queryOrderIdsOrTrackingNos = explode(',', $multiOrderIdOrTrackingNo);

            $query->where(function ($_query) use ($queryOrderIdsOrTrackingNos) {
                $_query->whereHas('boxes', function ($__query) use ($queryOrderIdsOrTrackingNos) {
                    $__query->whereIn('tracking_no', $queryOrderIdsOrTrackingNos);
                })
                ->orWhereIn('orderId', $queryOrderIdsOrTrackingNos);
            });
        }

        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to   = Carbon::parse($endDate)->endOfDay();

            $query->whereBetween('created_at', [$from, $to]);
        }

        $query->setEagerLoads([]);

        return $query;
    }

    /**
     * @throws LogicException
     */
    public function index(IndexRequest $request)
    {
        $search         = $request->all();
        $exportExcel    = $request->input('exportExcel', false);
        $ids            = $request->input('ids', null);
        $isPrinted      = $request->input('is_printed', null);
        $customChannel  = $request->input('custom_channel', null);

        $isQueryWarehouse = false;
        if (!$exportExcel || ($exportExcel && !$ids)) {
            $isQueryWarehouse = true;
        }
        $query = $this->dealCommonQueries($request, $search, $isQueryWarehouse);

        // 如果传递了 customChannel ，则找到关联的 bulk_outbound_order_deliveries 记录，只筛选这些记录的订单
        if ($customChannel !== null) {
            $query->whereHas('deliveries', function ($q) use ($customChannel) {
                $q->where('custom_channel', $customChannel);
            });
            $query->where('type', '!=', BulkOutboundOrder::TYPE_VC);
        }

        // label 是否已打印筛选
        if ($isPrinted !== null) {
            if ($isPrinted === 'true') {
                $query->whereNotNull('last_printed_at');
            } elseif ($isPrinted === 'false') {
                $query->whereNull('last_printed_at');
            }
        }
        if ($exportExcel) {
            if ($ids) {
                $query->whereIn('id', explode(',', $ids));
            }
            $query->select(BulkOutboundOrderWriter::selectFields());
            $orders = $query->get();

            //创建任务
            $user = Auth::guard('admin')->user();
            $dataRedis['list'] = (new BulkOutboundOrderWriter(
                $orders,
                BulkOutboundOrdersExcelWriter::$name
            ))->toDataArray();
            $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
            try {
                $makeData = BulkOutboundOrdersExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash'    => [
                            'warehouseId'              => $warehouseId,
                            'state'                    => $request->input('search-equals-state'),
                            'multiSkuOrBarCode'        => $request->input('multiSkuOrBarCode'),
                            'multiOrderIdOrTrackingNo' => $request->input('multiSkuOrBarCode'),
                        ],
                        'concurrency' => BulkOutboundOrdersExcelWriter::$concurrency,
                    ]
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = BulkOutboundOrdersExcelWriter::$name;
                // 抛入异步服务处理excel导出
                $res = (new AsyncTaskService())
                    ->redisLPush(BulkOutboundOrdersExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'task_name' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    BulkOutboundOrdersExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN,
                    [
                        Feishu::TAG_WATERMARK,
                        Feishu::TAG_OUTBOUND_ORDER
                    ]
                );
                Helper::writeLog(BulkOutboundOrdersExcelWriter::TYPE, $message);
                throw new LogicException($e->getMessage());
            }
        } else {
            $orders = $query->orderBy('deleted_at', 'desc')
                ->orderByRaw("
             CASE state
                WHEN 'waiting_for_sub_box' THEN 1
                WHEN 'waiting_for_tracking' THEN 2
                WHEN 'waiting_for_ship' THEN 3
                WHEN 'uncharged' THEN 4
                ELSE 5
            END, created_at desc")
                ->paginate(request('perPage', 20));
            if ($orders->isNotEmpty()) {
                $hiddenAttribute = [
                    'transport_meta', //有些order在这里有大量数据
                    'price_table',
                    'state_table',
                    'addtion_price_table',
                ];
                $orders->makeHidden($hiddenAttribute);
            }
            /** @var BulkOutboundOrder $order */
            foreach ($orders as $order) {
                $trackingsArr = $order->makeCachedTrackings(true);
                // 转化为前端使用的格式
                $order->trackings = $order->trackings(true, 2, $trackingsArr);
                $order->skus      = $order->getCachedSkus(true, 2);

                $order->scan_type_but_ignore = $order->scanTypeButIgnore();

                $references = [];
                foreach ($order->deliveries as $info) {
                    $references[] = ["reference_1" => $info->reference_1, "reference_2" => $info->reference_2];
                }

                $order->references = $references;
                unset($order->deliveries);
            }
        }

        return $this->response($orders);
    }

    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        //如果没有选定任何一种可作废的状态，直接返回0。（前端也应该判断是否出现按钮）
        $currentState = $request->input('search-equals-state');
        if (!$currentState || in_array($currentState, BulkOutboundOrder::adminCanNotDeleteStates())) { //注意是canNot的状态
            throw new LogicException('请先选择合适的状态。');
        } else {
            return $this->spreadBatchCommonDeal($request, BTaskAdminBulkOutboundOrdersDelete::class);
        }
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws Exception
     */
    // phpcs:ignore
    public function spreadBatchCommonDeal(Request $request, $serviceClass)
    {
        $preCheck = $request->input('preCheck', true);
        $search = $request->all();
        $isQueryWarehouse = true;
        $query = $this->dealCommonQueries($request, $search, $isQueryWarehouse);
        $query->setEagerLoads([]);

        $serviceClass::validTargetsQuery($query);

        if ($preCheck) { //只是获取可执行的单位的总数
            $totalTargetNum = $query->count();
            if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
                throw new LogicException('当前可执行的该类订单数目为' . $totalTargetNum . '，数目过大，请缩小筛选范围。');
            }
        } else {
            $originTargets = $query->pluck('id')->all();
            $service = $serviceClass::makeNew($originTargets, $this->currentUser(), ['search' => $search]);
            $service->dispatch();
            $totalTargetNum = $service->getTotalTargetNum();
        }

        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }

    public function editTracking($id, EditTrackingRequest $request)
    {
        $order = BulkOutboundOrder::find($id);
        return $this->response($order);
    }

    public function createAddtionPrice($id, CreateAddtionPriceRequest $request)
    {
        $order = BulkOutboundOrder::find($id);
        return $this->response($order);
    }

    public function storeAddtionPrice($id, Request $request)
    {
        $order = BulkOutboundOrder::find($id);

        $chargeName = $request->input('charge_name');
        $addtionName = $request->input('name');
        $addtionPrice = $request->input('price');
        $addtionRemark = $request->input('remark');

        $order->storeAddtionPrice($chargeName, $addtionName, $addtionPrice, $addtionRemark);

        return $this->response();
    }

    public function destroyAddtionPrice($id, Request $request)
    {
        $order = BulkOutboundOrder::find($id);

        $chargeName = $request->input('charge_name');
        $addtionName = $request->input('name');

        $order->destroyAddtionPrice($chargeName, $addtionName);

        return $this->response();
    }

    /**
     * 分页返回箱子数据
     * @param $id
     * @param GetBoxPageDataRequest $request
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     */
    public function getBoxPageData($id, GetBoxPageDataRequest $request)
    {
        $order = BulkOutboundOrder::query()->withTrashed()->find($id);

        if (is_null($order)) {
            throw new LogicException('订单不存在');
        }
        $boxIds = $order->deliveries->pluck('id')->toArray();
        $boxes = BulkOutboundOrderDeliveryBox::query()
            ->whereIn('delivery_id', $boxIds)
            ->with([
                'items.commodity',
            ])
            ->orderBy('id')
            ->paginate($request->input('perPage', 50));

        return $this->response($boxes);
    }

    public function show($id, ShowRequest $request)
    {
        /** @var BulkOutboundOrder $order */
        $order = $request->input('order');

        $order->load(
            [
                'deliveries.items.newBarcodes',
                'deliveries.items.commodity.storageItems.box.container',
                'deliveries.boxes.packingMaterial',
                'deliveries.shipTo',
            ]
        );

        $warehouseId = $order->warehouse_id;

        $order->deliveries->each(function ($delivery) use ($order, $warehouseId) {
            // 分页拿取箱子内的 items
            $delivery->boxesItemsBatch();
            $delivery->current_order = $order;

            $delivery->items->each(function ($item) use ($warehouseId) {
                // STC
                $item->total_mounted_count = $item->commodity->warehouseMountedCount($warehouseId);

                $storageItems = "";
                foreach ($item->commodity->storageItems as $storageItem) {
                    // 如果箱子物品的 mounted_count 为 0时，代表箱子已经被释放
                    if ($storageItem->mounted_count == 0) {
                        continue;
                    }
                    $box = $storageItem->box;
                    $container = $box->container;

                    if ($storageItem->count <= 0 || $container->warehouse_id != $warehouseId) {
                        continue;
                    }
                    $storageItems .= $box->tracking_no . ':' .
                        $container->join_container_id . ':' . $storageItem->count . '; ';
                }
                $item->storage_infos = $storageItems;
            });

            $delivery->boxes->each(function ($box) use ($order, $delivery) {
                $box->current_order = $order;
                $box->current_delivery = $delivery;
            });
        });
        /**
         * @psalm-suppress UndefinedMagicPropertyAssignment
         */
        $order->scan_type_but_ignore = $order->scanTypeButIgnore();

        $packingMaterials = PackingMaterial::query()->where('currency', $order->currency)->get();
        // 这一步将费用等的数据给计算出来，然后开始清除boxes的数据，boxes的数据在另外接口分页进行返回
        $order = json_encode($order);
        $order = json_decode($order, true);
        // 去除delivery 里面的boxes 的数据量，boxes相关的所有数据通过另外接口分页返回给前端
        foreach ($order['deliveries'] as $key => $delivery) {
            unset($order['deliveries'][$key]['boxes']);
            $order['deliveries'][$key]['boxes'] = [];
        }

        return $this->response(['data' => $order, 'meta' => compact('packingMaterials')]);
    }

    public function checkInventories(Request $request)
    {
        $ids = $request->input('ids');
        $ids = explode(',', $ids);

        $availableOrderIds = [];
        $tempStoragesCount = [];

        $orders = BulkOutboundOrder::setEagerLoads([])
            ->select(DB::raw("id, type, created_at, warehouse_id,
            (select string_agg(commodity_id || ':' || count, ',') from bulk_outbound_order_delivery_items
            left join bulk_outbound_order_deliveries on bulk_outbound_order_deliveries.id = bulk_outbound_order_delivery_items.delivery_id
            where bulk_outbound_order_deliveries.order_id = bulk_outbound_orders.id
            and bulk_outbound_orders.is_mws = false
            and bulk_outbound_orders.deleted_at IS NULL) as commodity_id_with_counts"))
            ->whereIn('id', $ids)
            ->whereIn('type', BulkOutboundOrder::batchPrintStates())
            ->orderBy('created_at', 'asc')
            ->get();

        \Log::info(json_encode($orders));

        foreach ($orders as $order) {
            $orderInventoryChecks = [];
            $commodityCounts = explode(',', $order->commodity_id_with_counts);

            // 构造订单所有产品的库存
            // $commodityCount => commodity_id:count
            foreach ($commodityCounts as $commodityCount) {
                $commodityCountList = explode(':', $commodityCount);
                $warehouseId = $order->warehouse_id;

                $commodityId = $commodityCountList[0];
                $count = $commodityCountList[1];

                $commodity = BulkCommodityWarehouse::query()
                    ->where('commodity_id', $commodityId)
                    ->where('warehouse_id', $warehouseId)
                    ->first();

                // 首次计算的产品先获取当前库存
                if (!isset($tempStoragesCount[$commodityId])) {
                    $tempStoragesCount[$commodityId] = $commodity->total_mounted_count;
                }

                if (!isset($orderInventoryChecks[$commodityId])) {
                    $orderInventoryChecks[$commodityId] = 0;
                }
                $orderInventoryChecks[$commodityId] += $count;
            }

            // 订单有一个产品的剩余库存不够，清空该订单所有产品待扣减的库存数
            foreach ($orderInventoryChecks as $commodityId => $count) {
                if ($tempStoragesCount[$commodityId] < $count) {
                    $orderInventoryChecks = [];
                    break;
                }
            }

            // 订单所有产品的库存都充足，待扣减库存数不为空
            if (!empty($orderInventoryChecks)) {
                $availableOrderIds[] = $order->id;

                foreach ($orderInventoryChecks as $commodityId => $count) {
                    $tempStoragesCount[$commodityId] -= $count;
                }
            }
        }

        return $this->response($availableOrderIds);
    }

    private function printLabelsByKafka(Request $request)
    {

        $ids = $request->input('ids');

        $logIDs = json_encode($ids);
        Helper::writeLog('kafka_bulk_print_labels', $logIDs . ' | start');

        if ($ids == '') {
            Helper::writeLog('kafka_bulk_print_labels', $logIDs . ' | exited with an error : no ids found');
            throw new LogicException("no ids found");
        }

        $ids = explode(',', $ids);



        $orders = BulkOutboundOrder::whereIn('id', $ids)
            ->whereIn('type', BulkOutboundOrder::batchPrintStates())
            ->orderBy('created_at', 'asc')
            ->get();

        if ($orders->count() == 0) {
            Helper::writeLog('kafka_bulk_print_labels', $logIDs . ' | exited with an error : no orders found');
            throw new LogicException('no orders found');
        }

        //把批次ID拼接字符串并进行sha256加密，作为任务的唯一标识
        //这里使用sha256而不是md5 ，是因为sonarqube扫描时会报md5不安全的问题
        $taskHash = hash('sha256', BTaskAdminBulkOutboundOrderPrintLabels::TYPE . join('|', $ids));
        Helper::writeLog('kafka_bulk_print_labels', $logIDs . ' | task hash ' . $taskHash);

        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);
        $task = $baskendTaskQuery->first();

        //由host选择强制重试
        if ($task && $task->status == BackendTask::STATUS_ENDED && request()->input('retry') == $task->id) {
            Helper::writeLog('kafka_bulk_print_labels', $logIDs . ' | force retried by host , task id : ' . $task->id);
            $task->delete();
            $task = null;
        }

        if ($task) {
            Helper::writeLog('kafka_bulk_print_labels', $logIDs . ' | data : ' . $task);

            //任务已经存在，显示任务进度和结果
            $html = view('admin.bulk.outbound-orders.print-labels', ['task' => $task]);
            return response($html);
        }

        $labelUrls = [];
        $currentPrintOrderId = []; //本次打印的订单id

        foreach ($orders as $order) {
            foreach ($order->boxes as $box) {
                if ($box->label_image_url) {
                    $labelUrls[] = $box->label_image_url;
                    if (!in_array($order->id, $currentPrintOrderId)) {
                        $currentPrintOrderId[] = $order->id;
                    }
                }
            }
        }

        if (empty($labelUrls)) {
            Helper::writeLog('kafka_bulk_print_labels', $logIDs . ' | exited with an error : no label urls found');
            throw new LogicException('no label urls found');
        }
        Helper::writeLog('kafka_bulk_print_labels', $logIDs . ' | label urls: ' . json_encode($labelUrls));

        // 更新 last_printed_at
        BulkOutboundOrder::whereIn('id', $currentPrintOrderId)
            ->each(function ($item) {
                $item->last_printed_at = Carbon::now();
                $item->save();
            });

        $error = '';
        try {
            //创建右上角任务
            BTaskAdminBulkOutboundOrderPrintLabels::makeNew(
                $ids,
                \Auth::guard('admin')->user(),
                [
                    'taskHash' => $taskHash,
                    'concurrency' => BTaskAdminBulkOutboundOrderPrintLabels::$concurrency,
                ]
            );

            //生产消息提交给Kafka
            $message = array();
            $message['taskHash'] = $taskHash;
            $message['taskType'] = BTaskAdminBulkOutboundOrderPrintLabels::TYPE;
            $message['apiType'] = 'pdf-merge';
            $message['ids'] = $ids;
            $message['fileUrls'] = $labelUrls;

            AdminBulkOutboundOrderPrintLabels::dispatch($message);
            Helper::writeLog('kafka_bulk_print_labels', $logIDs . ' | disptached with message : ' . json_encode($message));
        } catch (LogicException $e) {
            $error = $e->getMessage();
        }
        $html = view('admin.bulk.outbound-orders.print-labels', ['task' => null, 'error' => $error]);
        return response($html);
    }

    /**
     * 批量打印大宗订单label；合并多个PDF为一个PDF
     * @throws
     */
    public function printLabels(Request $request)
    {
        return $this->printLabelsByKafka($request);
    }

    public function getLastPrintedAt(GetLastPrintedAtRequest $request)
    {
        $ids = $request->input('ids');
        $ids = explode(',', $ids);
        $orders = BulkOutboundOrder::whereIn('id', $ids)
            ->orderBy('created_at', 'asc')
            ->get();
        $lastPrintedAt = [];
        foreach ($orders as $order) {
            $lastPrintedAt[$order->id] = $order->last_printed_at;
        }
        return $this->response($lastPrintedAt);
    }

    public function printPickList($id, PrintPickListRequest $request)
    {
        /** @var BulkOutboundOrder $order */
        $order = BulkOutboundOrder::find($id);

        if (!$order->canPrintBatch()) {
            throw new LogicException("订单状态错误{$order->state}, 无法查看拣货单.");
        }

        // 转运订单
        if ($order->is_transport) {
            $commodities = $order->commodityStorages();

            return view('admin.bulk.outbound-orders.pick-list-transport', ['order' => $order, 'commodities' => $commodities]);
        } else {
            // 非转运订单
            $pickLists = [];
            foreach ($order->items as $orderItem) {
                // 读出下架方案，并按照储位合并
                $backLogs = WarehousesStorageCommoditiesBacklog::with('commodity')->where([
                    'source_id' => $order->id,
                    'commodity_id' => $orderItem->commodity_id,
                ])
                ->get();

                foreach ($backLogs as $backLog) {
                    if (!isset($pickLists[$backLog->warehouses_storages_id])) {
                        $pickLists[$backLog->warehouses_storages_id] = $backLog;
                    } else {
                        $pickLists[$backLog->warehouses_storages_id]->count += $backLog->count;
                    }
                }
            }

            return view('admin.bulk.outbound-orders.pick-list', ['order' => $order, 'pickLists' => $pickLists]);
        }
    }

    public function printSubBoxList($id, PrintSubBoxListRequest $request)
    {
        /** @var BulkOutboundOrder $order */
        $order = $request->input('order');

        if (!$order->canPrintSubBox()) {
            throw new \Exception(__("invalid-order-state", ['state' => $order->state]));
        }

        $boxes = $order->boxCommodityStorages();

        return view('admin.bulk.outbound-orders.subbox-list', ['order' => $order, 'boxes' => $boxes]);
    }

    public function update($id, Request $request)
    {
        $tray_count = $request->input('tray_count');

        $order = BulkOutboundOrder::find($id);
        $order->meta = array_merge($order->meta ?? [], ['tray_count' => $tray_count]);
        $order->save();

        return $this->response();
    }

    private function getLabelsByKafka($id)
    {
        Helper::writeLog('kafka_bulk_get_labels', $id . ' | task start');

        $order = BulkOutboundOrder::find($id);

        if (!$order) {
            Helper::writeLog('kafka_bulk_get_labels', $id . ' | task exited with an error : no ids found');
            return $this->response([], 'no order found', 400);
        }

        $imageUrls = [];

        foreach ($order->deliveries as $delivery) {
            foreach ($delivery->boxes as $box) {
                if ($box->isAutoUpsLabel()) {
                    $imageUrls[] = $box->getLabelImageUrl();
                }
            }
        }


        if (empty($imageUrls)) {
            Helper::writeLog('kafka_bulk_get_labels', $id . ' | task exited with an error : no orders found');
            return $this->response([], 'no labels found', 400);
        }
        Helper::writeLog('kafka_bulk_get_labels', 'image urls: ' . json_encode($imageUrls));

        //把批次ID拼接字符串并进行sha256加密
        //这里使用sha256而不是md5 ，是因为sonarqube扫描时会报md5不安全的问题
        $taskHash = hash('sha256', BTaskAdminBulkOutboundOrderGetLabels::TYPE . $id);
        Helper::writeLog('kafka_bulk_get_labels', $id . ' | task hash ' . $taskHash);

        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);
        $task = $baskendTaskQuery->first();

        //由host选择强制重试
        if ($task && $task->status == BackendTask::STATUS_ENDED && request()->input('retry') == $task->id) {
            Helper::writeLog('kafka_bulk_get_labels', $id . ' | task force retried by host , task id : ' . $task->id);
            $task->delete();
            $task = null;
        }

        if ($task) {
            Helper::writeLog('kafka_bulk_get_labels', $id . ' | task data : ' . $task);
            $html = view('admin.bulk.outbound-orders.get-labels', ['task' => $task]);
            return response($html);
        }

        //创建右上角任务
        BTaskAdminBulkOutboundOrderGetLabels::makeNew([$id], \Auth::guard('admin')->user(), ['taskHash' => $taskHash]);
        //生产消息提交给Kafka
        $message = array();
        $message['taskHash'] = $taskHash;
        $message['taskType'] = BTaskAdminBulkOutboundOrderGetLabels::TYPE;
        $message['apiType'] = 'pdf-merge';
        $message['ids'] = $id;
        $message['fileUrls'] = $imageUrls;

        AdminBulkOutboundOrderGetLabels::dispatch($message);
        Helper::writeLog('kafka_bulk_sget_labels', $id . ' | task disptached with message : ' . json_encode($message));
        $html = view('admin.bulk.outbound-orders.get-labels', ['task' => null]);
        return response($html);
    }

    public function getLabels($id)
    {
        return $this->getLabelsByKafka($id);
    }

    public function getLabel($id, Request $request)
    {
        $order = BulkOutboundOrder::find($id);
        $order->getLabel();
        $order->auto_label = 1;
        $order->save();

        return $this->response();
    }

    public function changeState($id, Request $request)
    {
        $order   = BulkOutboundOrder::find($id);
        $message = null;

        $eventName = $request->input('event');

        if ($eventName == 'confirm-tracking') {
            foreach ($order->deliveries as $deliveryIndex => $delivery) {
                $channel = $delivery->shipping_channel_key;
                foreach ($delivery->boxes()->get() as $boxIndex => $box) {
                    // 没填Tracking
                    if (is_null($box->tracking_no)) {
                        if ($channel == 'truck' && $boxIndex != 0) {
                        } else {
                            $message = '发货信息' . ($deliveryIndex + 1) . '中的第' . ($boxIndex + 1) . '箱无Tracking信息，请补充';
                            throw new LogicException($message);
                        }
                    }
                }
            }
            $order->runEvent('confirm_tracking');
            $message = '确认成功';
        }

        if ($eventName == 'confirm-ship') {
            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING);
            try {
                if (
                    in_array($order->type, BulkOutboundOrder::typesForScan())
                    && $order->state === BulkOutboundOrder::STATE_WAITING_FOR_SHIP
                ) {
                    if (!$order->scanTypeButIgnore()) {
                        throw new LogicException("该订单必须通过扫描来发货。");
                    }
                }

                $order->charge();
            } catch (LogicException $e) {
                throw new LogicException($e->getMessage());
            } catch (UserStatementException | Exception $e) {
                //余额不足 进入未扣费状态
                if ($order->canRunEvent('deduce_failed')) {
                    $order->runEvent('deduce_failed');
                }

                throw new UserStatementException($e->getMessage());
            }

            $message = '添加待扣费队列成功';
        }

        try {
            $wxUser = WxUser::where('user_id', $order->user_id)->first();

            if ($wxUser) {
                $wechatService = new WeChatService();
                //查找订单商品 出库数量 及库存数
                $deliveries = $order->deliveries()->get();
                $product = '';
                $count = '';
                $storage = '';
                foreach ($deliveries as $delivery) {
                    foreach ($delivery->items()->get() as $item) {
                        $bulkCommodity = BulkCommodity::find($item->commodity_id);
                        $product .= $bulkCommodity->declareChineseName . ",";
                        $count .= $item->count . ",";
                        $storage .= $bulkCommodity->warehouseMountedCount($order->warehouse_id) . ",";
                    }
                }

                $params = [
                    "first" => ["value" => '你的商品已出库成功。'],
                    "keyword1" => ["value" => Carbon::now()->toDateTimeString()],
                    "keyword2" => ["value" => $order->user->username],
                    "keyword3" => ['value' => rtrim($product, ',')],
                    "keyword4" => ["value" => rtrim($count, ',')],
                    "keyword5" => ["value" => rtrim($storage, ',')],
                    'remark' => ["value" => '']
                ];

                $templateId = config('weixin.template.outbound_order_notice');
                $wechatService->sendTpl($templateId, $params, $wxUser->openid);
            }
        } catch (\Exception $exception) {
            Helper::WriteLog('send_error', "Bulk:" . $exception->getMessage());
        }

        return $this->response([], $message);
    }

    public function subBox($id)
    {
        $order = BulkOutboundOrder::find($id);

        foreach ($order->deliveries as $index => $delivery) {
            try {
                $delivery->subBoxFulfilled();
            } catch (LogicException $exception) {
                $message = '发货信息' . ($index + 1) . '中的' . $exception->getMessage() . '请修改分箱信息';
                return $this->response([], $message, 400);
            }
        }

        $order->runEvent('sub_box');

        return $this->response(['redirect' => url('admin.bulk-outbound-orders.index')], '分箱成功');
    }

    public function destroy($id)
    {
        $order = BulkOutboundOrder::find($id);
        if ($order && $order->canAdminDelete()) {
            $order->delete();
        }

        return $this->response();
    }

    /**
     * 包裹照、尺寸照片、尺寸数据存档
     * @param ParcelImgArchiveRequest $request
     * @return JsonResponse
     * @throws BindingResolutionException
     */
    public function parcelImgArchive(ParcelImgArchiveRequest $request)
    {
        $data = $request->all();

        DB::transaction(function () use ($data) {
            /** @var BulkOutboundOrderDeliveryBox $box */
            $box = $data['box'];
            $box->dimension_info = [
                'length'            => $data['length'],
                'width'             => $data['width'],
                'height'            => $data['height'],
                'unit'              => $data['unit'],
                'dimensionImageSrc' => $data['dimensionImageSrc'],
                'parcelImageSrc'    => $data['parcelImageSrc'],
            ];
            $box->save();
        });

        return $this->response();
    }
}
