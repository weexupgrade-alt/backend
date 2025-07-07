<?php

namespace App\Http\Controllers\Admin;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\Http\Requests\Admin\BulkOutboundOrders\GetBoxPageDataRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\GetLastPrintedAtRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\ParcelImgArchiveRequest as BulkOutboundOrdersParcelImgArchiveRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\PrintPickListRequest;
use App\Http\Requests\Admin\BulkOutboundOrders\PrintSubBoxListRequest;
use App\Http\Requests\Admin\OutboundOrders\ParcelImgArchiveRequest;
use App\Http\Requests\Admin\OutboundOrdersController\ChangeOrderShippingChannelRequest;
use App\Http\Requests\Admin\OutboundOrdersController\ChangeShippingChannelRequest;
use App\Http\Requests\Admin\OutboundOrdersController\ChangeStateRequest;
use App\Http\Requests\Admin\OutboundOrdersController\CheckInventoriesRequest;
use App\Http\Requests\Admin\OutboundOrdersController\DestroyAddtionPriceRequest;
use App\Http\Requests\Admin\OutboundOrdersController\DestroyRequest;
use App\Http\Requests\Admin\OutboundOrdersController\EditRequest;
use App\Http\Requests\Admin\OutboundOrdersController\FinishSortRequest;
use App\Http\Requests\Admin\OutboundOrdersController\GetLabelRequest;
use App\Http\Requests\Admin\OutboundOrdersController\GetLabelsRequest;
use App\Http\Requests\Admin\OutboundOrdersController\IndexRequest;
use App\Http\Requests\Admin\OutboundOrdersController\SearchRequest;
use App\Http\Requests\Admin\OutboundOrdersController\ShowRequest;
use App\Http\Requests\Admin\OutboundOrdersController\SpreadBatchDeleteRequest;
use App\Http\Requests\Admin\OutboundOrdersController\StoreAddtionPriceRequest;
use App\Http\Requests\Admin\OutboundOrdersController\SubBoxRequest;
use App\Http\Requests\Admin\OutboundOrdersController\UpdateRequest;
use App\Jobs\Kafka\AdminBulkOutboundOrderGetLabels;
use App\Jobs\Kafka\AdminBulkOutboundOrderPrintLabels;
use App\Jobs\Temu\BulkOrderDeleteStatus;
use App\Jobs\Temu\OrderDeleteStatus;
use App\Jobs\Tiktok\BulkOrderRequestCancel;
use App\Jobs\Tiktok\OrderRequestCancel;
use App\MessageHelper;
use App\Models\HybridPickingOrderJob;
use App\Models\RobotOrderJob;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\PackingMaterial;
use App\Scopes\OutboundOrderTypeScope;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Outbound\OutboundOrdersExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Outbound\OutboundOrderWriter;
use App\Services\Business\BackendTask\BTaskAdminBulkOutboundOrderGetLabels;
use App\Services\Business\BackendTask\BTaskAdminBulkOutboundOrderPrintLabels;
use App\Services\Business\BackendTask\BTaskAdminOutboundOrdersDelete;
use App\Services\External\WeChatService;
use App\Services\Global\SnowflakeService;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Global\Validation\WarehouseAcl;
use App\Services\Internal\Notify\Feishu;
use App\ShippingChannel;
use App\Warehouse;
use App\WxUser;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OutboundOrdersController extends BaseController
{
    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    public function search(SearchRequest $request)
    {
        // 原始 tracking
        $tracking = $request->input('query1');
        $formatedTrackings = Helper::formatTracking($tracking);

        // 若所有条件都不匹配，则验证失败
        if (!$formatedTrackings['result']) {
            throw new LogicException(Helper::trans('geometry-externally.upload-post.tracking-invalid'), 422);
        }

        // 扫描进来的原始orderID或Tracking
        $query1 = $formatedTrackings['originalTrackingNo'];
        // 使用tracking规范自动调整的Tracking
        $query2 = $formatedTrackings['formatedTrackingNo'];
        $query3 = $formatedTrackings['extra'] ?? '';

        if (strlen($query1) < 1 || strlen($query2) < 1) {
            return $this->response([], Helper::trans("outbound-orders.search.tracking-empty"), 422);
        }
        //$query1长度大于34的时候$query3必填
        if (strlen($query1) >= 34 && strlen($query3) < 1) {
            return $this->response([], Helper::trans("outbound-orders.search.query3-empty"), 422);
        }

        $order = OutboundOrder::decideTrashed()
            ->with('items.commodity')
            ->where(function (Builder $query) use ($query1, $query2, $query3) {
                $query->where('orderId', $query1)
                    ->orWhere('tracking_no', $query1)
                    ->orWhere('orderId', $query2)
                    ->orWhere('tracking_no', $query2);

                if (strlen($query1) >= 34 && strlen($query3) >= 1) {
                    $query->orWhere('orderId', $query3)
                        ->orWhere('tracking_no', $query3);
                }
            });

        // 按tracking搜索时，限制半年内的订单
        // 匹配 query1 是否是 O812022505090002 格式的订单号
        if (!OutboundOrder::validOrderId($query1)) {
            $order->where('created_at', '>=', Carbon::now()->subMonths(6));
        }

        $order = $order->first();

        if (is_null($order)) {
            return $this->response([], Helper::trans("outbound-orders.search.order-not-found"), 422);
        }

        // 检查订单所在仓库与当前登录仓库是否一致
        WarehouseAcl::validateOrderWarehouseOwnership($order->warehouse_id);

        // 小包订单
        $newItems = [];
        if ($order->isSmallOrder()) {
            if (is_null($request->input('skip-state-check')) && !$order->isState(OutboundOrder::STATE_SORTED)) {
                $humanState = $order->humanState();
                return $this->response([], Helper::trans("outbound-orders.search.invalid-state", ['state' => $humanState . $order->state . $order->orderId]), 422);
            }

            // 去掉渠道显性判断 PAC_SS 7. 是否允许执行扣费
            // PAC_SS 渠道,未填写价格不允许执行扣费
            /** @var ShippingChannel|null $shippingChannel */
            $shippingChannel = $order->getShippingChannel();
            if ($shippingChannel && !$shippingChannel->canExecCharge($order)) {
                throw new LogicException(Helper::trans("outbound-orders.search.channel-without-fee", [
                    'orderId' => $order->orderId,
                    'channel' => $order->shipping_channel_key
                ]));
            }

            if ($request->input('source-from') == 'return-order-claim' && !$order->user->can_claim) {
                return $this->response([], Helper::trans("exceptions.unactivated-return-order-service"), 422);
            }

            $order->makeHidden(['price_table', 'prices_table']);
            $data = $order->toArray();

            foreach ($data['items'] as $item) {
                // 追溯合并前的 SKU
                $item['commodity']['old_barCode'] = $item['commodity']['platformBarCodes'];
                $item['commodity']['old_SKU'] = $item['commodity']['platformSKUs'];

                $exists = false;

                foreach ($newItems as $key => $newItem) {
                    // 存在一样的商品 需要合并
                    if ($newItem['commodity_id'] == $item['commodity_id']) {
                        $newItems[$key]['count'] += $item['count'];
                        $exists = true;
                        break;
                    }
                }
                if (!$exists) {
                    $newItems[] = $item;
                }
            }
        } elseif ($order->isBulkOrder()) {
            /** @var BulkOutboundOrder $order */
            $order = $order; // 避免静态检查报错

            if (!in_array($order->order_type, BulkOutboundOrder::typesForScan())) {
                return $this->response([], Helper::trans("outbound-orders.search.invalid-type", ['type' => $order->order_type]), 422);
            }
            if (!$order->isState(BulkOutboundOrder::STATE_SORTED)) {
                $humanState = $order->state;
                return $this->response([], Helper::trans("outbound-orders.search.invalid-state", ['state' => $humanState]), 422);
            }

            $data = $order->toArray();
            $newItems = [];

            foreach ($order->hasManyItems as $item) {
                $exists = false;
                foreach ($newItems as $key => $newItem) {
                    // 存在一样的商品 需要合并
                    if ($newItem['commodity_id'] == $item->commodity_id) {
                        $newItems[$key]['count'] += $item->count;
                        $exists = true;
                        break;
                    }
                }
                if (!$exists) {
                    $_new = [
                        'commodity_id' => $item->commodity_id,
                        'count' => $item->count,
                        'commodity' => Commodity::query()->find($item->commodity_id)
                    ];

                    // 追溯合并前的 SKU
                    $_new['commodity']['old_barCode'] = $_new['commodity']->platformBarCodes;
                    $_new['commodity']['old_SKU'] = $_new['commodity']->platformSKUs;
                    $newItems[] = $_new;
                }
            }
            $data['package_type'] = $order->package_type;
            $data['label_image_url'] = $order->label_image_url;
        }

        $data['items'] = $newItems;
        return $this->response($data);
    }

    public function edit($id, EditRequest $request)
    {
        $order = OutboundOrder::withTrashed()->where('id', $id)->with(['items.commodity', 'shipTo'])->first();

        return $this->response($order);
    }

    public function show($id, ShowRequest $request)
    {
        /** @var OutboundOrder $order */
        $order = OutboundOrder::query()
            ->withTrashed()
            ->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->find($id);

        if (!$order) {
            throw new LogicException(Helper::trans("outbound-orders.common.order-not-found"));
        }

        if (in_array($order->order_type, BulkOutboundOrder::supportOrderTypes())) {
            /** @var OutboundOrder $order */
            $order = BulkOutboundOrder::query()
                ->withTrashed()
                ->find($id);

            $order->load(
                [
                    'items.newBarcodes',
                    'items.commodity.storageItems.box.container',
                    'boxes.packingMaterial',
                    'shipTo',
                ]
            );

            $warehouseId = $order->warehouse_id;

            // 分页拿取箱子内的 items
            $order->boxesItemsBatch();

            $order->items->each(function ($item) use ($warehouseId) {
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

            /**
             * @psalm-suppress UndefinedMagicPropertyAssignment
             */
            $order->scan_type_but_ignore = $order->scanTypeButIgnore(); /** @phpstan-ignore-line */

            $packingMaterials = PackingMaterial::query()->where('currency', $order->currency)->get();
            // 这一步将费用等的数据给计算出来，然后开始清除boxes的数据，boxes的数据在另外接口分页进行返回
            $order = json_decode($order, true);
            // 去除delivery 里面的boxes 的数据量，boxes相关的所有数据通过另外接口分页返回给前端
            unset($order['boxes']);
            return $this->response(['data' => $order, 'meta' => compact('packingMaterials')]);
        } else {
            $order = OutboundOrder::query()
                ->withTrashed()
                ->with(['items.commodity', 'shipTo'])
                ->find($id);
            $order->getSortDetail();
            return $this->response($order->appendShowAttribute());
        }
    }

    protected function dealCommonQueries(Request $request, bool $isQueryWarehouse)
    {
        $queryMultiOrderId = $request->input('queryMultiOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryState = $request->input('queryState');
        $queryChannel = $request->input('queryChannel');
        $queryShopName = $request->input('queryShopName');
        $queryIsMultiOrder = $request->input('queryIsMultiOrder');
        $queryDateRange = $request->input('queryDateRange');
        $queryRefNo = $request->input('queryRefNo');
        $queryTrackingStatus = $request->input('queryTrackingStatus', null);
        $SKU = $request->input('SKU');
        $orderType = $request->input('orderType');
        $isTransport = $request->input('isTransport');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $customChannel = $request->input('custom_channel', null);
        $exportExcel = $request->input('exportExcel', false);

        $isOutOfStock = $request->input('isOutOfStock', null);
        if (is_numeric($isOutOfStock) && $isOutOfStock == 1) {
            $isOutOfStock = true;
        } elseif (is_numeric($isOutOfStock) && $isOutOfStock == 0) {
            $isOutOfStock = false;
        }

        $idIn = [0]; //放一个1占位
        $useIdIn = false;
        // 精准查询移除时间限制
        $removeTime = false;

        $ordersQuery = OutboundOrder::query()
            ->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->orderBy('outbound_orders.deleted_at', 'desc')
            ->orderBy('outbound_orders.created_at', 'desc');
        $ordersQuery->when($isTransport !== null, function ($query) use ($isTransport) {
            return $query->where('is_transport', $isTransport ? true : false);
        });

        // 如果传递了 customChannel ，则找到关联的 bulk_outbound_order_deliveries 记录，只筛选这些记录的订单
        $ordersQuery->when($customChannel !== null, function ($query) use ($customChannel) {
            return $query->where('custom_channel', $customChannel == 0 ? 0 : 1);
        });

        if ($orderType) {
            $ordersQuery->where('order_type', $orderType);
        }

        if ($isQueryWarehouse) {
            $ordersQuery->where('warehouse_id', $warehouseId);
        }

        if ($SKU) {
            $querySkus = explode(',', $SKU);

            if (count($querySkus) > 1) {
                $commodities = Commodity::query()->select(['id', 'user_id'])
                    ->whereIn('SKU', $querySkus)
                    ->orWhereIn('barCode', $querySkus)->get();
            } else {
                $qSku = array_pop($querySkus);
                $commodities = Commodity::query()->select(['id', 'user_id'])
                    ->where('SKU', 'like', '%' . $qSku . '%')
                    ->orWhere('barCode', 'like', '%' . $qSku . '%')->get();
            }
            if ($commodities->isNotEmpty()) {
                $ordersQuery->whereIn('user_id', $commodities->pluck('user_id'))
                    ->whereExists(function ($query) use ($commodities) {
                        $query->select(DB::raw(1))
                            ->from('order_items')
                            ->whereColumn('outbound_orders.id', 'order_items.orderable_id')
                            ->whereIn('order_items.commodity_id', $commodities->pluck('id'))
                            ->whereNull('order_items.deleted_at');
                    });
            }
        }

        if ($queryMultiOrderId) {
            $queryOrderIds = explode(',', $queryMultiOrderId);

            // 先提前找出订单，避免复杂的查询；
            $idIn = array_merge(OutboundOrder::query()->withTrashed()->whereIn('orderId', $queryOrderIds)
                ->orWhereIn('tracking_no', $queryOrderIds)
                ->orWhereIn('erp_order_id', $queryOrderIds)
                ->pluck('id')->toArray(), $idIn);

            $toArray = OutboundOrderDeliveryBox::whereIn('tracking_no', $queryOrderIds)
                ->pluck('order_id')
                ->toArray();

            $idIn = array_merge($toArray, $idIn);

            $useIdIn = true;
            $removeTime = true;
        }

        if ($queryShopName) {
            $ordersQuery->where('shop_name', 'like', '%' . $queryShopName . '%');
        }

        if ($queryUserId) {
            $ordersQuery->where('user_id', $queryUserId);
        }

        if ($queryState) {
            if ($queryState == 'deleted') {
                $ordersQuery->onlyTrashed();
            } else {
                $ordersQuery->where('outbound_orders.state', $queryState);
            }
        } else {
            $ordersQuery->withTrashed();
        }

        if ($queryChannel) {
            $ordersQuery->where('shipping_channel_key', $queryChannel);
        }

        if ($queryIsMultiOrder != null) {
            $ordersQuery->where('item_count', $queryIsMultiOrder == 'true' ? '>' : '=', 1);
        }

        if ($queryRefNo) {
            $queryRefNos = explode(",", $queryRefNo);
            $idIn = array_merge(
                OutboundOrder::query()->withTrashed()->whereIn('ref_no', $queryRefNos)
                    ->orWhereIn('reference_1', $queryRefNos)
                    ->orWhereIn('reference_2', $queryRefNos)
                    ->pluck('id')->toArray(),
                $idIn
            );

            $useIdIn = true;
            $removeTime = true;
        }

        if ($queryTrackingStatus) {
            $ordersQuery->where('outbound_orders.state', 'finished')
                ->where('delivery_info', $queryTrackingStatus);
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            // 导出时限制查询范围不能超过三个月
            if ($exportExcel && $from->copy()->endOfDay()->floatDiffInMonths($to) > 3 && !$removeTime) {
                throw new LogicException(Helper::trans("outbound-orders.index.export-time-range-exceeded"));
            }
            $ordersQuery->whereBetween('outbound_orders.created_at', [$from, $to]);
            $removeTime = true;
        }

        if (true === $isOutOfStock) {
            $ordersQuery->where('stock_sufficiency', false);
        } elseif (false === $isOutOfStock) {
            $ordersQuery->where('stock_sufficiency', true);
        }

        $ordersQuery->when($useIdIn, function ($query) use ($idIn) {
            return $query->whereExists(function ($subQuery) use ($idIn) {
                $subQuery->selectRaw('1')
                    ->from(DB::raw('(VALUES ' . implode(',', array_map(function ($id) {
                            return "($id)";
                    }, $idIn)) . ') AS t(id)'))
                    ->whereColumn('t.id', 'outbound_orders.id');
            });
        });

        $returnParams = [];
        return [$ordersQuery, $returnParams, $removeTime];
    }

    /**
     * @throws BindingResolutionException
     * @throws LogicException
     */
    public function index(IndexRequest $request)
    {
        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);
        $queryState = $request->input('queryState');
        $isPrinted = $request->input('is_printed', null);
        $queryUserId = $request->input('queryUserId');
        $isQueryWarehouse = false;

        // 当不导出Excel, 或者导出Excel但没有指定ID时，需要查询仓库
        $isQueryWarehouse = !$exportExcel || !$ids;

        list($ordersQuery, $qParams, $removeTime) = $this->dealCommonQueries($request, $isQueryWarehouse);

        // label 是否已打印筛选
        if ($isPrinted !== null) {
            if ($isPrinted === 'true') {
                $ordersQuery->whereNotNull('last_printed_at');
            } elseif ($isPrinted === 'false') {
                $ordersQuery->whereNull('last_printed_at');
            }
        }

        $ordersQuery->with(['items.commodity', 'shipTo', 'shipOrderAddress', 'boxes', 'boxes.packingMaterial', 'boxes.items.commodity', 'hasManyItems.commodity']);

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            if ($ids) {
                $ordersQuery->whereIn('id', explode(',', $ids));
            }
            //默认三个月
            if (!$removeTime) {
                $to = now()->endOfDay();
                $from = $to->copy()->addMonths(-3)->startOfDay();
                $ordersQuery->whereBetween('outbound_orders.created_at', [$from, $to]);
            }
            //创建任务
            $user = Auth::guard('admin')->user();
            $list = $ordersQuery->with(['warehouse', 'items', 'items.commodity'])->get();
            $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            $dataRedis['exportName'] = OutboundOrdersExcelWriter::getExcelName(
                $queryUserId ?: $user->id,
                $warehouse->code
            );
            $dataRedis['list'] = (new OutboundOrderWriter(
                $list,
                $dataRedis['exportName'],
                'deleted' == $queryState
            ))->toDataArray();
            try {
                $makeData = OutboundOrdersExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [
                            'queryMultiOrderId' => $request->input('queryMultiOrderId'),
                            'queryUserId' => $request->input('queryUserId'),
                            'queryState' => $request->input('queryState'),
                            'queryChannel' => $request->input('queryChannel'),
                            'queryShopName' => $request->input('queryShopName'),
                            'queryIsMultiOrder' => $request->input('queryIsMultiOrder'),
                            'queryDateRange' => $request->input('queryDateRange'),
                            'queryRefNo' => $request->input('queryRefNo'),
                            'queryTrackingStatus' => $request->input('queryTrackingStatus', null),
                            'SKU' => $request->input('SKU'),
                        ],
                        'concurrency' => OutboundOrdersExcelWriter::$concurrency,
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['deleted'] = (bool)$queryState;
                // 抛入异步服务处理excel导出
                $res = (new AsyncTaskService())
                    ->redisLPush(OutboundOrdersExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    OutboundOrdersExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException(Helper::trans("exceptions.common.message", [
                    'message' => $e->getMessage()
                ]));
            }
        }


        $pagination = $this->paginate(
            $ordersQuery,
            request('page', 1),
            request('perPage', 20),
            [
                'fule_rate', 'service_charge_rate',
                'price_table', 'prices_table', 'has_volume_weight', 'label_image_url'
            ]
        );

        $orders = $pagination->getCollection();
        foreach ($orders as $order) {
            // 转化为前端使用的格式
            $order->trackings = $order->trackings(true, 2);
            $order->skus = $order->getCachedSkus(true, 2);

            $references = [];
            $has_custom_channel = $order->isCustomChannel();
            $references[] = ["reference_1" => $order->reference_1, "reference_2" => $order->reference_2];
            $order->has_custom_channel = $has_custom_channel;
            $order->references = $references;
        }
        $pagination->setCollection($orders);
        return $this->response($pagination);
    }


    public function spreadBatchDelete(SpreadBatchDeleteRequest $request)
    {
        //如果没有选定任何一种可作废的状态，直接返回0。（前端也应该判断是否出现按钮）
        return $this->spreadBatchCommonDeal($request, BTaskAdminOutboundOrdersDelete::class);
    }

    /**
     * @param Request $request
     * @param $serviceClass
     * @return \Illuminate\Http\JsonResponse
     */
    protected function spreadBatchCommonDeal(Request $request, $serviceClass)
    {
        $preCheck = $request->input('preCheck', true);
        $search = $request->all();  //目前仅仅是为了记录在task中，和实际搜索无关。
        $isQueryWarehouse = true;
        list($query, $qParams) = $this->dealCommonQueries($request, $isQueryWarehouse);
        $query->setEagerLoads([]);

        $serviceClass::validTargetsQuery($query);

        if ($preCheck) { //预检，只是返回可执行的单位的总数
            $totalTargetNum = $query->count();
            if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
                throw new LogicException(Helper::trans("outbound-orders.spread-batch-common-deal.too-many-orders", [
                    'count' => $totalTargetNum
                ]));
            }
        } else { //放入后台异步任务执行
            $originTargets = $query->pluck('id')->all();
            $service = $serviceClass::makeNew($originTargets, $this->currentUser(), ['search' => $search]);
            $service->dispatch();
            $totalTargetNum = $service->getTotalTargetNum();
        }

        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }

    /**
     * @param ChangeShippingChannelRequest $request
     * @return JsonResponse
     * 变更物流渠道的查询接口
     */
    public function changeShippingChannel(ChangeShippingChannelRequest $request)
    {
        $orderId = $request->input('orderId');
        $commit = $request->input('commit');

        $order = null;
        $flushMessage = null;

        if ($commit) {
            if (0 === strpos($orderId, '420')) {
                $orderId = substr($orderId, 9);
            }

            $order = OutboundOrder::with('items')
                ->where(function ($query) use ($orderId) {
                    return $query->where('orderId', $orderId)
                        ->orWhere('tracking_no', $orderId);
                })
                ->first();

            if (!$order) {
                return $this->response([], Helper::trans("outbound-orders.change-shipping-channel.order-not-found"), 404);
            }

            // 订单所属仓库与当前登录仓库不一致
            WarehouseAcl::validateOrderWarehouseOwnership($order->warehouse_id);

            if ($order->isBulkOrder()) {
                return $this->response([], Helper::trans("outbound-orders.change-shipping-channel.unsupported-type", ['type' => $order->order_type]), 400);
            }
        }

        return $this->response(compact(
            'orderId',
            'flushMessage',
            'order'
        ));
    }

    /**
     * 变更订单物流渠道
     * @param mixed $id
     * @param ChangeOrderShippingChannelRequest $request
     * @return JsonResponse|mixed
     */
    public function changeOrderShippingChannel($id, ChangeOrderShippingChannelRequest $request)
    {
        /** @var OutboundOrder $order */
        $order = $request->input('order');
        $newChannelKey = $request->input('newChannelKey');

        try {
            $order->changeShippingChannel($newChannelKey);
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        }

        MessageHelper::notifyShippingChannelChanged(
            $order->user_id,
            $order->orderId,
            $order->tracking_no,
            $order->warehouse_id
        );
        return $this->response();
    }

    public function destroy($id, DestroyRequest $request)
    {
        /** @var Outboundorder|BulkOutboundOrder $order */
        $order = $this->getOneOrder($id);

        // 大宗订单
        if (BulkOutboundOrder::class == get_class($order)) {
            if (!$order->canAdminDelete()) {
                throw new LogicException(Helper::trans("outbound-orders.destroy.cannot-delete"));
            }
        } else {
            // 小包订单
            if (!$order->adminCanDelete()) {
                throw new LogicException(Helper::trans("outbound-orders.destroy.cannot-delete"));
            }
        }

        DB::transaction(function () use ($order) {
            if ($order->isTemuOrder()) {
                if (BulkOutboundOrder::class == get_class($order)) {
                    BulkOrderDeleteStatus::dispatch($order, $order->state, $order->state, Helper::getCurrentRequestUUidAndUserAndRoleName())
                        ->onQueue('temu:bulk-order-admin-delete-status')->afterCommit();
                } else {
                    OrderDeleteStatus::dispatch($order, $order->state, $order->state, Helper::getCurrentRequestUUidAndUserAndRoleName())
                        ->onQueue('temu:order-admin-delete-status')->afterCommit();
                }
            } elseif ($order->isTiktokOrder()) {
                if (BulkOutboundOrder::class == get_class($order)) {
                    BulkOrderRequestCancel::dispatch($order, Helper::getCurrentRequestUUidAndUserAndRoleName())
                        ->onQueue('tiktok:bulk-order-request-cancel')->afterCommit();
                } else {
                    OrderRequestCancel::dispatch($order, Helper::getCurrentRequestUUidAndUserAndRoleName())
                        ->onQueue('tiktok:order-request-cancel')->afterCommit();
                }
            } else {
                $order->delete();
            }
            // 有对应的机器人拣货作业，则把作业更新为已作废
            if (
                $robotOrderJob = RobotOrderJob::query()
                    ->whereHas('tasks', function (Builder $query) use ($order) {
                        $query->where('orderable_id', $order->id);
                    })
                    ->orderByDesc('created_at')
                    ->first()
            ) {
                $robotOrderJob->state = RobotORderJob::STATE_DESTROYED;
                $robotOrderJob->save();

                // 检查对应机器人拣货批次的完成情况
                $robotOrderJob->batchOutboundOrder->checkIsRobotCompleted();
            }

            // 有对应的混合拣货作业，则把作业更新为已作废
            if (
                $hybridOrderJob = HybridPickingOrderJob::query()
                    ->whereHas('tasks', function (Builder $query) use ($order) {
                        $query->where('orderable_id', $order->id);
                    })
                    ->orderByDesc('created_at')
                    ->first()
            ) {
                $hybridOrderJob->state = HybridPickingOrderJob::STATE_DESTROYED;
                $hybridOrderJob->save();

                // 检查对应混合拣货批次的完成情况
                $hybridOrderJob->batchOutboundOrder->checkIsHybridCompleted();
            }
        });

        return $this->response();
    }

    /**
     * 手动完成分拣
     * @param mixed $id
     * @return JsonResponse
     * @throws LogicException
     * @throws BindingResolutionException
     */
    public function finishSort($id, FinishSortRequest $request)
    {
        /** @var Outboundorder|BulkOutboundOrder $order */
        $order = $this->getOneOrder($id);

        if (!$order) {
            throw new LogicException(Helper::trans("outbound-orders.finish-sort.order-canceled"));
        }

        if ($order->hasSorted()) {
            throw new LogicException(Helper::trans("outbound-orders.finish-sort.already-sorted"));
        }

        DB::transaction(function () use ($order) {
            $order->runEvent('finish_sort');

            // 有对应的机器人拣货作业，则把作业更新为已分拣
            if (
                $robotOrderJob = RobotOrderJob::query()
                    ->whereHas('tasks', function (Builder $query) use ($order) {
                        $query->where('orderable_id', $order->id)
                            ->where('orderable_type', OutboundOrder::class);
                    })
                    ->orderByDesc('created_at')
                    ->first()
            ) {
                $robotOrderJob->state = RobotORderJob::STATE_MANUAL_SORTED;
                $robotOrderJob->save();

                // 检查对应机器人拣货批次的完成情况
                $robotOrderJob->batchOutboundOrder->checkIsRobotCompleted();
            }

            // 有对应的混合拣货作业，则把作业更新为已分拣
            if (
                $hybridOrderJob = HybridPickingOrderJob::query()
                    ->whereHas('tasks', function (Builder $query) use ($order) {
                        $query->where('orderable_id', $order->id)
                            ->where('orderable_type', OutboundOrder::class);
                    })
                    ->orderByDesc('created_at')
                    ->first()
            ) {
                $hybridOrderJob->state = HybridPickingOrderJob::STATE_MANUAL_SORTED;
                $hybridOrderJob->save();

                // 检查对应混合拣货批次的完成情况
                $hybridOrderJob->batchOutboundOrder->checkIsHybridCompleted();
            }
        });

        return $this->response();
    }

    /**
     * 包裹照、尺寸照片、尺寸数据存档
     * @param Request $request
     * @return JsonResponse
     * @throws BindingResolutionException
     */
    public function parcelImgArchive($id, Request $request)
    {
        $order = $this->getOneOrder($id);

        if (BulkOutboundOrder::class == get_class($order)) {
            $request->offsetSet('bulkOutboundOrderId', $order->id);

            $request = app(BulkOutboundOrdersParcelImgArchiveRequest::class);
            $request->merge($request->all());
            $data = $request->all();

            DB::transaction(function () use ($data) {
                /** @var OutboundOrderDeliveryBox $box */
                $box = $data['box'];
                $box->dimension_info = [
                    'length' => $data['length'],
                    'width' => $data['width'],
                    'height' => $data['height'],
                    'unit' => $data['unit'],
                    'dimensionImageSrc' => $data['dimensionImageSrc'],
                    'parcelImageSrc' => $data['parcelImageSrc'],
                ];
                $box->save();
            });
        } else {
            $request->offsetSet('outboundOrder', $order);

            $request = app(ParcelImgArchiveRequest::class);
            $request->merge($request->all());
            $data = $request->all();

            DB::transaction(function () use ($data) {
                /** @var OutboundOrder $outboundOrder */
                $outboundOrder = $data['outboundOrder'];
                $outboundOrder->dimension_info = [
                    'length' => $data['length'],
                    'width' => $data['width'],
                    'height' => $data['height'],
                    'unit' => $data['unit'],
                    'dimensionImageSrc' => $data['dimensionImageSrc'],
                    'parcelImageSrc' => $data['parcelImageSrc'],
                ];
                $outboundOrder->save();
            });
        }

        return $this->response();
    }

    public function getLabel($id, GetLabelRequest $request)
    {
        $order = $this->getOneOrder($id);


        // 非大宗出库单
        if (BulkOutboundOrder::class != get_class($order)) {
            throw new LogicException(Helper::trans("outbound-orders.common.unsupported-order-type", [
                'type' => $order->order_type
            ]));
        }
        $order->getLabel();
        $order->auto_label = 1;
        $order->save();

        return $this->response();
    }

    public function subBox($id, SubBoxRequest $request)
    {
        $order = $this->getOneOrder($id);

        // 非大宗出库单
        if (BulkOutboundOrder::class != get_class($order)) {
            throw new LogicException(Helper::trans("outbound-orders.sub-box.unsupported-order-type", [
                'type' => $order->order_type
            ]));
        }

        try {
            $order->subBoxFulfilled();
        } catch (LogicException $exception) {
            $message = $exception->getMessage() . Helper::trans("outbound-orders.sub-box.modify-box-info");
            return $this->response([], $message, 400);
        }

        $order->runEvent('sub_box');

        return $this->response(['redirect' => url('admin.outbound-orders.index')], Helper::trans("outbound-orders.sub-box.success"));
    }

    public function changeState($id, ChangeStateRequest $request)
    {
        $order = $this->getOneOrder($id);
        $message = null;

        $eventName = $request->input('event');

        if ($eventName == 'confirm-tracking') {
            $channel = $order->shipping_channel_key;
            foreach ($order->boxes()->get() as $boxIndex => $box) {
                // 没填Tracking
                if (is_null($box->tracking_no)) {
                    if ($channel == 'truck' && $boxIndex != 0) {
                    } else {
                        // @codingStandardsIgnoreLine
                        $message = '发货信息1中的第' . ($boxIndex + 1) . '箱无Tracking信息，请补充';
                        throw new LogicException(Helper::trans("outbound-orders.change-state.missing-tracking", [
                            'boxIndex' => $boxIndex + 1
                        ]));
                    }
                }
            }
            $order->runEvent('confirm_tracking');
            $message = Helper::trans("outbound-orders.change-state.confirm-success");
        }

        if ($eventName == 'confirm-ship') {
            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
            try {
                if (
                    in_array($order->order_type, BulkOutboundOrder::typesForScan())
                    && $order->state === BulkOutboundOrder::STATE_SORTED
                ) {
                    if (!$order->scanTypeButIgnore()) {
                        throw new LogicException(Helper::trans("outbound-orders.change-state.must-scan-to-ship"));
                    }
                }

                $order->charge();
            } catch (LogicException $e) {
                throw new LogicException(Helper::trans("exceptions.common.message", [
                    'message' => $e->getMessage()
                ]));
            } catch (UserStatementException | Exception $e) {
                //余额不足 进入未扣费状态
                if ($order->canRunEvent('deduce_failed')) {
                    $order->runEvent('deduce_failed');
                }

                throw new UserStatementException($e->getMessage());
            }

            $message = Helper::trans("outbound-orders.change-state.charge-queue-success");
        }

        try {
            $wxUser = WxUser::where('user_id', $order->user_id)->first();

            if ($wxUser) {
                $wechatService = new WeChatService();
                //查找订单商品 出库数量 及库存数
                $product = '';
                $count = '';
                $storage = '';
                foreach ($order->items()->get() as $item) {
                    /** @var Commodity $commodity */
                    $commodity = Commodity::find($item->commodity_id);
                    $product .= $commodity->declareChineseName . ",";
                    $count .= $item->count . ",";
                    $storage .= $commodity->warehouseMountedCount($order->warehouse_id) . ",";
                }

                $params = [
                    // @codingStandardsIgnoreLine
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


    /**
     * @desc 打印运单|平台自提直连|ups承运 - backendTask任务
     * @param $id
     * @return JsonResponse
     * @throws LogicException|Exception
     */
    private function getLabelsByKafka($id)
    {
        Helper::writeLog('kafka_bulk_get_labels', $id . ' | task start');

        $order = $this->getOneOrder($id);
        // 非大宗出库单
        if (BulkOutboundOrder::class != get_class($order)) {
            throw new LogicException(Helper::trans("outbound-orders.get-labels-by-kafka.unsupported-type", [
                'type' => $order->order_type
            ]));
        }

        $imageUrls = [];

        if ($order->isThird()) {
            if ($order->label_image_url) {
                $imageUrls[] = $order->label_image_url;
            }
        } else {
            foreach ($order->boxes as $box) {
                if ($box->isAutoUpsLabel()) {
                    $imageUrls[] = $box->getLabelImageUrl();
                }
            }
        }

        if (empty($imageUrls)) {
            Helper::writeLog('kafka_bulk_get_labels', $id . ' | task exited with an error : no orders found');
            throw new LogicException(Helper::trans("outbound-orders.get-labels.no-labels-found"));
        }
        Helper::writeLog('kafka_bulk_get_labels', 'image urls: ' . json_encode($imageUrls));

        //把批次ID拼接字符串并进行sha256加密
        //这里使用sha256而不是md5 ，是因为sonarqube扫描时会报md5不安全的问题
        $taskHash = hash('sha256', BTaskAdminBulkOutboundOrderGetLabels::TYPE . $id);
        Helper::writeLog('kafka_bulk_get_labels', $id . ' | task hash ' . $taskHash);

        //检查是否存在同批次的后台任务
        $task = BackendTask::whereJsonContains('params', ['taskHash' => $taskHash])->first();

        //由host选择强制重试
        if ($task && $task->status == BackendTask::STATUS_ENDED && request()->input('retry') == $task->id) {
            Helper::writeLog('kafka_bulk_get_labels', $id . ' | task force retried by host , task id : ' . $task->id);
            $task->delete();
            $task = null;
        }

        if ($task) {
            Helper::writeLog('kafka_bulk_get_labels', $id . ' | task data : ' . $task);
            return $this->response(['task' => $task, 'error' => '']);
        }

        $error = '';
        try {
            //创建右上角任务
            BTaskAdminBulkOutboundOrderGetLabels::makeNew([$id], \Auth::guard('admin')->user(), ['taskHash' => $taskHash])->trySaveTaskStarted();
            //生产消息提交给Kafka
            $message = array();
            $message['taskHash'] = $taskHash;
            $message['taskType'] = BTaskAdminBulkOutboundOrderGetLabels::TYPE;
            $message['apiType'] = 'pdf-merge';
            $message['ids'] = $id;
            $message['fileUrls'] = $imageUrls;

            AdminBulkOutboundOrderGetLabels::dispatch($message);
            Helper::writeLog('kafka_bulk_sget_labels', $id . ' | task disptached with message : ' . json_encode($message));
        } catch (LogicException $e) {
            $error = $e->getMessage();
        }

        return $this->response(['task' => null, 'error' => $error]);
    }

    /**
     * @desc 打印运单|平台自提直连|ups承运
     * @param $id
     * @return JsonResponse
     * @throws LogicException
     */
    public function getLabels($id, GetLabelsRequest $request)
    {
        return $this->getLabelsByKafka($id);
    }


    public function checkInventories(CheckInventoriesRequest $request)
    {
        $ids = $request->input('ids');
        $ids = explode(',', $ids);

        $availableOrderIds = [];
        $tempStoragesCount = [];

        $orders = BulkOutboundOrder::setEagerLoads([])
            ->select(DB::raw("id, type, order_type, created_at, warehouse_id,
            (select string_agg(commodity_id || ':' || count, ',') from order_items
            left join outbound_orders on outbound_orders.id = order_items.orderable_id
            where outbound_orders.is_mws = false
            and outbound_orders.deleted_at IS NULL) as commodity_id_with_counts"))
            ->whereIn('id', $ids)
            ->whereIn('order_type', BulkOutboundOrder::batchPrintStates())
            ->orderBy('created_at', 'asc')
            ->get();

        Log::info(json_encode($orders));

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

                $commodity = CommodityWarehouse::query()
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
                /** @psalm-suppress InvalidOperand */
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


    /**
     * 按实际订单类型返回一个订单
     */
    private function getOneOrder($id)
    {
        $order = OutboundOrder::query()
            ->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->find($id);

        if (!$order) {
            throw new LogicException(Helper::trans("outbound-orders.common.order-not-found"));
        }

        if (in_array($order->order_type, BulkOutboundOrder::supportOrderTypes())) {
            $order = BulkOutboundOrder::query()->find($id);
        } else {
            $order = OutboundOrder::query()->find($id);
        }

        return $order;
    }


    /**
     * @deprecated
     * 批量打印大宗订单label；合并多个PDF为一个PDF
     */
    private function printLabelsByKafka(Request $request)
    {
        helper::deprecatedLog(__METHOD__);

        $ids = $request->input('ids');

        $logIDs = json_encode($ids);
        Helper::writeLog('kafka_bulk_print_labels', $logIDs . ' | start');

        if ($ids == '') {
            Helper::writeLog('kafka_bulk_print_labels', $logIDs . ' | exited with an error : no ids found');
            throw new LogicException(Helper::trans("outbound-orders.print-labels.no-ids-found"));
        }

        $ids = explode(',', $ids);


        $orders = BulkOutboundOrder::whereIn('id', $ids)
            ->whereIn('order_type', BulkOutboundOrder::batchPrintStates())
            ->orderBy('created_at', 'asc')
            ->get();

        if ($orders->count() == 0) {
            Helper::writeLog('kafka_bulk_print_labels', $logIDs . ' | exited with an error : no orders found');
            throw new LogicException(Helper::trans("outbound-orders.print-labels.no-orders-found"));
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
            if ($order->label_image_url) {
                $labelUrls[] = $order->label_image_url;
                if (!in_array($order->id, $currentPrintOrderId)) {
                    $currentPrintOrderId[] = $order->id;
                }
            }
        }

        if (empty($labelUrls)) {
            Helper::writeLog('kafka_bulk_print_labels', $logIDs . ' | exited with an error : no label urls found');
            throw new LogicException(Helper::trans("outbound-orders.print-labels.no-label-urls-found"));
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
            )->trySaveTaskStarted();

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
     * @deprecated
     * 批量打印大宗订单label；合并多个PDF为一个PDF
     */
    public function printLabels(Request $request)
    {
        Helper::deprecatedLog(__METHOD__);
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

    public function storeAddtionPrice($id, StoreAddtionPriceRequest $request)
    {
        /** @var BulkOutboundOrder $order */
        $order = $request->input('order');

        $chargeName = $request->input('charge_name');
        $addtionName = $request->input('name');
        $addtionPrice = $request->input('price');
        $addtionRemark = $request->input('remark');

        $order->storeAddtionPrice($chargeName, $addtionName, $addtionPrice, $addtionRemark);

        return $this->response();
    }

    public function destroyAddtionPrice($id, DestroyAddtionPriceRequest $request)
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
            throw new LogicException(Helper::trans("outbound-orders.common.order-not-found"));
        }
        if ($order->isNotTransfer()) {
            throw new LogicException(Helper::trans("outbound-orders.get-box-page-data.not-transfer-order"));
        }
        $boxIds = $order->boxes->pluck('id')->toArray();
        $boxes = OutboundOrderDeliveryBox::query()
            ->whereIn('id', $boxIds)
            ->with([
                'items.commodity',
            ])
            ->orderBy('id')
            ->paginate($request->input('perPage', 50));

        return $this->response($boxes);
    }

    /**
     * @desc 出库单-打印拣货单(批量中转)[等待分箱|等待tracking|等待箱唛]-无backendTask
     * @param $id
     * @param PrintPickListRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function printPickList($id, PrintPickListRequest $request)
    {
        /** @var BulkOutboundOrder $order */
        $order = BulkOutboundOrder::find($id);

        if (!$order->canPrintBatch()) {
            throw new LogicException(Helper::trans("outbound-orders.print-pick-list.invalid-order-state", [
                'state' => $order->state
            ]));
        }

        // 转运订单
        if ($order->is_transport) {
            $commodities = $order->commodityStorages();
            foreach ($commodities as $commodity) {
                $commodity['storages']->each(function ($storage) {
                    $storage->load(['box.container', 'box.entryBox']);
                });
            }
            return $this->response(['order' => ['id' => $order->id, 'orderId' => $order->orderId], 'commodities' => $commodities, 'pickLists' => null, 'is_transport' => true]);
        } else {
            // 非转运订单
            $pickLists = [];
            foreach ($order->items as $orderItem) {
                // 读出下架方案，并按照储位合并
                $backLogs = WarehouseStorageCommodityBacklog::with('commodity')->where([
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

            /** @var WarehouseStorageCommodityBacklog $pickList */
            foreach ($pickLists as $pickList) {
                /** @psalm-suppress UndefinedMagicPropertyAssignment */
                $pickList->barcode = $pickList->commodity->barCode;  /** @phpstan-ignore-line */
                /** @psalm-suppress UndefinedMagicPropertyAssignment */
                $pickList->join_container_id = $pickList->container->join_container_id;  /** @phpstan-ignore-line */
                /** @psalm-suppress UndefinedMagicPropertyAssignment */
                $pickList->total_mounted_count = $pickList->container->total_mounted_count;  /** @phpstan-ignore-line */
            }
            return $this->response(['order' => ['id' => $order->id, 'orderId' => $order->orderId], 'commodities' => null, 'pickLists' => $pickLists, 'is_transport' => false]);
        }
    }


    /**
     * @desc 打印分箱单(大宗类)[等待tracking|等待发货|已完成] - 无backendTask
     * @param $id
     * @param PrintSubBoxListRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function printSubBoxList($id, PrintSubBoxListRequest $request)
    {
        /** @var BulkOutboundOrder $order */
        $order = $request->input('order');

        if (!$order->canPrintSubBox()) {
            throw new LogicException(Helper::trans("exceptions.invalid-order-state", ['state' => $order->state]));
        }

        $boxes = $order->boxCommodityStorages();
        return $this->response(['order' => ['id' => $order->id, 'orderId' => $order->orderId], 'boxes' => $boxes]);
    }

    public function update($id, UpdateRequest $request)
    {
        /** @var BulkOutboundOrder $order */
        $order = $request->input('order');

        $tray_count = $request->input('tray_count');

        $order->meta = array_merge($order->meta ?? [], ['tray_count' => $tray_count]);
        $order->save();

        return $this->response();
    }
}
