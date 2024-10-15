<?php

namespace App\Http\Controllers\Bulk;

use App\AdminUser;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\PackingMaterial;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\BulkCommodityStorageRecordsExcelWriter;
use App\Services\AsyncTask\ExcelWriter\BulkOutboundOrderBoxExcelWriter;
use App\Services\AsyncTask\ExcelWriter\BulkOutboundOrdersHomeExcelWriter;
use App\Services\BackendTask\BTaskBulkOutboundOrdersConfirm;
use App\Services\BackendTask\BTaskBulkOutboundOrdersDelete;
use App\Services\ExcelReader\BulkOutboundOrderBillToThirdReader;
use App\Services\ExcelReader\BulkOutboundOrderCustomerLabelReader;
use App\Services\ExcelReader\BulkOutboundOrderTransferReader;
use App\Services\ExcelReader\BulkOutboundOrderVcReader;
use App\Services\ExcelReader\MutipleSheetReader;
use App\Services\ExcelWriter\BulkOutboundOrderBoxWriter;
use App\Services\ExcelWriter\BulkOutboundOrderWriter;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class OutboundOrdersController extends BaseController
{
    use ChainQuerySearch;

    protected function orderQuery()
    {
        return BulkOutboundOrder::query()->where('user_id', \auth()->id());
    }

    protected function findOrder($id): BulkOutboundOrder
    {
        return $this->orderQuery()->find($id);
    }

    protected function dealCommonQueries(Request $request, array $search, bool $isQueryWarehouse)
    {
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $queryDateRange = $request->input('queryDateRange');
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $multiOrderIdOrTrackingNo = $request->input('multiOrderIdOrTrackingNo');    //指定订单号/跟踪号
        $relatesMultiFieldsEquals = $request->input('search-relatesMultiFieldsEquals-deliveries|reference_1,reference_2');//指定参考号搜索
        $state = $request->input('search-equals-state'); //为了是否删除的筛选, 其他的筛选在 ChainQuerySearch 做了

        // 导出Excel时设置的参数
        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);
        // 精准查询移除时间限制
        $removeTime = false;

        $searchOpLimits = [
            'multiEquals' => ['orderId'],
            'relatesMultiEquals' => ['boxes|tracking_no'],
        ];

        //指定参考号搜索
        if ($relatesMultiFieldsEquals) {
            $removeTime = true;
        }

        $query = $this->chainQueryFromSearch($this->orderQuery(), $search, $searchOpLimits)
            ->where('is_mws', false);

        if ($ids && $exportExcel) {
            $removeTime = true;
        }

        if ($state) {
            if ($state == 'deleted') {
                $query->onlyTrashed();
            }
        } else {
            $query->withTrashed();
        }

        if ($isQueryWarehouse) {
            $query->where('warehouse_id', $warehouseId);
        }

        if ($multiOrderIdOrTrackingNo) {
            $queryOrderIdsOrTrackingNos = explode(',', $multiOrderIdOrTrackingNo);

            $query->where(function ($_query) use ($queryOrderIdsOrTrackingNos) {
                $_query->whereHas('boxes', function ($__query) use ($queryOrderIdsOrTrackingNos) {
                    $__query->whereIn('tracking_no', $queryOrderIdsOrTrackingNos);
                })
                    ->orWhereIn('orderId', $queryOrderIdsOrTrackingNos);
            });
            $removeTime = true;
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

        //订单号/跟踪号”、“参考号”有值时会去掉时间搜索
        if (!$removeTime) {
            // 默认时间查询范围
            $from = Carbon::now()->subMonths(3)->startOfDay();
            $to = Carbon::now()->endOfDay();
            $startDate = $from->toDateString();
            $endDate = $to->toDateString();
            if ($queryDateRange) {
                [$startDate, $endDate] = explode(' - ', $queryDateRange);
                $from = Carbon::parse($startDate)->startOfDay();
                $to = Carbon::parse($endDate)->endOfDay();
                if ($from->copy()->endOfDay()->diffInMonths($to) > 3) {
                    throw new LogicException('查询时间范围不能超过三个月');
                }
            }
            $query->whereBetween('created_at', [$from, $to]);
        }

        $query->setEagerLoads([]);

        return $query;
    }

    public function index(Request $request)
    {
        $search = $request->all();
        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);
        $customChannel = $request->input('custom_channel', null); //是否自提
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

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            if ($ids) {
                $query->whereIn('id', explode(',', $ids));
            }
            $query->select(BulkOutboundOrderWriter::selectFields());
            $orders = $query->get();
            //创建任务
            $dataRedis['exportName'] = BulkOutboundOrdersHomeExcelWriter::$name;
            $dataRedis['list'] = (new BulkOutboundOrderWriter($orders, \auth()->id() . $dataRedis['exportName']))->toDataArray();
            try {
                $makeData = BulkOutboundOrdersHomeExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    \auth()->user(),
                    [
                        'taskHash'    => [
                            'queryMultiOrderId'   => $request->input('queryMultiOrderId'),
                            'queryUserId'         => $request->input('queryUserId'),
                            'queryState'          => $request->input('queryState'),
                            'queryChannel'        => $request->input('queryChannel'),
                            'queryShopName'       => $request->input('queryShopName'),
                            'queryIsMultiOrder'   => $request->input('queryIsMultiOrder'),
                            'queryDateRange'      => $request->input('queryDateRange'),
                            'queryRefNo'          => $request->input('queryRefNo'),
                            'queryTrackingStatus' => $request->input('queryTrackingStatus', null),
                            'SKU'                 => $request->input('SKU'),
                        ],
                        'concurrency' => BulkOutboundOrdersHomeExcelWriter::$concurrency,
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                // 抛入异步服务处理excel导出
                $res = (new AsyncTaskService())
                    ->redisLPush(BulkOutboundOrdersHomeExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    BulkOutboundOrdersHomeExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException($e->getMessage());
            }
        } else {
            $orders = $query->orderBy('created_at', 'desc')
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
            foreach ($orders as $order) {
                $trackingsArr = $order->makeCachedTrackings(true);
                // 转化为前端使用的格式
                $order->trackings = $order->trackings(true, 2, $trackingsArr);
                $order->skus = $order->getCachedSkus(true, 2);

                $references = [];
                $has_custom_channel = false;
                foreach ($order->deliveries as $info) {
                    $references[] = ["reference_1" => $info->reference_1, "reference_2" => $info->reference_2];
                    if ($info->custom_channel == 1) {
                        $has_custom_channel = true;
                    }
                }
                $order->has_custom_channel = $has_custom_channel;
                $order->references = $references;
                unset($order->deliveries);
            }
        }

        return $this->response($orders);
    }

    public function spreadBatchConfirm(Request $request)
    {
        $serviceClass = BTaskBulkOutboundOrdersConfirm::class;

        $specificIds = $request->input('specificIds', null);
        if ($specificIds && strlen($specificIds) > 1) {
            $specificIds = explode(',', $specificIds);
            if (count($specificIds) < 2) {
                throw new LogicException('当前页有错误发生，请刷新重试。');
            }
            if (count($specificIds) > 50) {
                throw new LogicException('您选择的标的数已超过单页操作上限。');
            }
            return $this->spreadBatchCommonDeal($request, $serviceClass, $specificIds);
        }

        //只有草稿状态的订单可以确认。
        $currentState = $request->input('search-equals-state');
        if (!$currentState || BulkOutboundOrder::STATE_DRAFT !== $currentState) {
            throw new LogicException('请先选择合适的状态。');
        } else {
            //只选择草稿状态的订单
            $request->merge(['search-equals-state' => BulkOutboundOrder::STATE_DRAFT]);
            return $this->spreadBatchCommonDeal($request, $serviceClass);
        }
    }

    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        //如果用户没有选定任何一种可作废的状态，直接返回0。（前端也应该判断是否出现按钮）
        $currentState = $request->input('search-equals-state');
        if (!$currentState || in_array($currentState, BulkOutboundOrder::canNotDeleteStates())) { //注意是canNot的状态
            throw new LogicException('请先选择合适的状态。');
        } else {
            return $this->spreadBatchCommonDeal($request, BTaskBulkOutboundOrdersDelete::class);
        }
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws Exception
     */
    public function spreadBatchCommonDeal(Request $request, $serviceClass, $specificIds = [])
    {
        $search = $request->all();

        if (count($specificIds) > 0) { //如果是指定了一批ID，那么就直接按它们来生成任务
            $service = $serviceClass::makeNew($specificIds, Auth::user(), ['search' => $search]);
            $service->dispatch();
            $totalTargetNum = $service->getTotalTargetNum();
            return $this->response(['totalTargetNum' => $totalTargetNum]);
        }

        $preCheck = $request->input('preCheck', true);
        $isQueryWarehouse = true;
        $query = $this->dealCommonQueries($request, $search, $isQueryWarehouse);
        if (BTaskBulkOutboundOrdersConfirm::class == $serviceClass) {
            // 大宗跨页批量确认按照创建时间从早到晚开始
            $query->orderBy('created_at', 'asc');
            // 大宗跨页批量确认限制最大数量为$maxTargetsNum
            $query->limit($serviceClass::$maxTargetsNum);
        }
        $query->setEagerLoads([]);

        $serviceClass::validTargetsQuery($query);

        if ($preCheck) { //只是获取可执行的单位的总数
            $totalTargetNum = $query->count();
            if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
                throw new LogicException('当前可执行的该类订单数目为' . $totalTargetNum . '，数目过大，请缩小筛选范围。');
            }
        } else {
            $originTargets = $query->pluck('id')->all();
            $service = $serviceClass::makeNew($originTargets, Auth::user(), ['search' => $search]);
            $service->dispatch();
            $totalTargetNum = $service->getTotalTargetNum();
        }

        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }

    public function remarkEdit($id)
    {
        $order = $this->orderQuery()->find($id);
        return $this->response(['order' => $order]);
    }

    public function remarkSave(Request $request, $id)
    {
        $order = $this->orderQuery()->find($id);
        $remark = $request->input('remark');

        $order->remark = $remark;
        $order->save();

        return $this->response();
    }

    /**
     * 分页返回箱子数据
     * @param $id
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     */
    public function getBoxPageData($id, Request $request)
    {
        $order = $this->orderQuery()->withTrashed()->find($id);

        if (is_null($order)) {
            throw new LogicException('订单不存在');
        }
        $boxIds = $order->deliveries->pluck('id')->toArray();
        /** @var mixed $boxes */
        $boxes = BulkOutboundOrderDeliveryBox::query()
            ->whereIn('delivery_id', $boxIds)
            ->with([
                'items.commodity',
            ])
            ->orderBy('id')
            ->paginate($request->input('perPage', 50));

        $boxesCollect = $boxes->getCollection();
        $boxesCollect->each(function ($box) use ($order) {
            $box->label_image_url = $order->type == BulkOutboundOrder::TYPE_CUSTOMER_LABEL ? $box->label_image_url : null;
        });
        $boxes->setCollection($boxesCollect);
        return $this->response($boxes);
    }

    public function show($id)
    {
        $order = $this->orderQuery()->withTrashed()->find($id);

        $order->load([
            'deliveries.items.newBarcodes',
            'deliveries.items.commodity.storageItems.box.container',
            'deliveries.boxes.packingMaterial',
            'deliveries.shipTo',
        ]);

        $order->deliveries->each(function ($delivery) use ($order) {
            // 分页拿取箱子内的 items
            $delivery->boxesItemsBatch();
            $delivery->current_order = $order;

            $delivery->boxes->each(function ($box) use ($order, $delivery) {
                $box->current_order = $order;
                $box->current_delivery = $delivery;
                $box->label_image_url = $order->type == BulkOutboundOrder::TYPE_CUSTOMER_LABEL ? $box->label_image_url : null;
            });
        });

        if (isset($order->price_table['items'])) {
            $priceTable = $order->price_table;
            foreach ($priceTable['items'] as $key => $item) {
                unset($item['base']);
                unset($item['operation']);
                $priceTable['items'][$key] = $item;
            }
            $order->price_table = $priceTable;
        }

        $packingMaterials = PackingMaterial::query()->where('currency', $order->currency)->get();
        // 这一步将费用等的数据给计算出来，然后开始清除boxes的数据，boxes的数据在另外接口分页进行返回
        $order = json_encode($order);
        $order = json_decode($order, true);
        // 去除delivery 里面的boxes 的数据量，boxes相关的所有数据通过另外接口分页返回给前端
        foreach ($order['deliveries'] as $key => $delivery) {
            unset($order['deliveries'][$key]['boxes']);
            $order['deliveries'][$key]['boxes'] = [];
        }
        return $this->response(['data' => ['order' => $order], 'meta' => compact('packingMaterials')]);
    }

    public function edit($id)
    {
        $order = $this->orderQuery()
            ->with('deliveries.items.commodity')
            ->with('deliveries.shipTo')
            ->with('deliveries.boxes')
            ->find($id);
        return $this->response(['order' => $order]);
    }

    public function destroy($id)
    {
        $order = $this->orderQuery()->find($id);
        if ($order) {
            // 包含TEMU订单不能删除
            if ($order->temuBulkBatchOrder) {
                throw new LogicException('该订单目已发送至TEMU，请在TEMU中操作。');
            }
            if ($order->canDelete()) {
                $order->delete();
            } else {
                throw new LogicException('该订单目前状态已无法删除，请联系至美通。');
            }
        }

        return $this->response();
    }

    public function update($id, Request $request)
    {
        $this->validate($request, [
            'warehouseId' => 'integer|max:999999999999999999',
            'refNo' => 'string|max:255',
        ]);

        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $isTransport = $request->input('isTransport', false);
        $billThirdParty = $request->json('billThirdParty', []);
        $refNo = $request->input('refNo');

        $deliveries = $request->json('deliveries', []);
        $boxes = $request->json('boxes');

        $order = $this->orderQuery()->find($id);
        if (count($deliveries) > $order->deliveries->count()) {
            throw new LogicException("禁止新增发货单");
        }

        if ($order->state != BulkOutboundOrder::STATE_DRAFT) {
            throw new LogicException("State draft required.");
        }

        DB::transaction(function () use ($order, $warehouseId, $deliveries, $boxes, $billThirdParty, $isTransport, $refNo) {
            $order->setBillThirdPartyInOrder($billThirdParty);

            $order->is_transport = $isTransport;
            $order->warehouse_id = $warehouseId;
            $order->ref_no = $refNo;
            $order->transport_meta = $isTransport ? $deliveries : null;

            $order->save();

            $order->deliveries()->delete();

            if ($order->type == BulkOutboundOrder::TYPE_CUSTOMER_LABEL) {
                $order->createCustomerLabelOrderFromData($boxes, null, $deliveries);
            } elseif ($order->type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
                $order->createBillToThirdOrderFromData($deliveries);
            } else {
                $order->createOrderFromData($deliveries, $order->is_transport);
            }
        });

        return $this->response();
    }

    public function create(Request $request)
    {
        $type = $request->input('type');

        if (is_null($type) || !in_array($type, BulkOutboundOrder::supportOrderTypes())) {
            return $this->response(['types' => BulkOutboundOrder::types(),]);
        }

        return $this->response();
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'warehouseId' => 'integer|max:999999999999999999',
            'refNo' => 'string|max:255',
        ]);

        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $type = $request->input('type');
        $isTransport = $request->input('isTransport', false);
        $billThirdParty = $request->json('billThirdParty', []);
        $refNo = $request->input('refNo');
        $deliveries = $request->json('deliveries');
        if (!empty($deliveries) && count($deliveries) > 1) {
            throw new LogicException('禁止创建多个发货单');
        }
        $boxes = $request->json('boxes');

        if (is_null($type) || !in_array($type, BulkOutboundOrder::supportOrderTypes())) {
            throw new LogicException("Unknown order type.");
        }

        DB::transaction(function () use ($warehouseId, $deliveries, $boxes, $type, $billThirdParty, $isTransport, $refNo) {
            $order = new BulkOutboundOrder();

            $order->setBillThirdPartyInOrder($billThirdParty);

            $order->is_transport = $isTransport;

            if ($isTransport) {
                $order->transport_meta = $deliveries;
            }

            $order->warehouse_id = $warehouseId;
            $order->user_id = \auth()->id();
            $order->type = $type;
            $order->ref_no = $refNo;
            $order->save();

            if ($order->type == BulkOutboundOrder::TYPE_CUSTOMER_LABEL) {
                $order->createCustomerLabelOrderFromData($boxes, null, $deliveries);
            } elseif ($order->type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
                $order->createBillToThirdOrderFromData($deliveries);
            } else {
                $order->createOrderFromData($deliveries, $isTransport);
            }
        });

        return $this->response();
    }

    public function batchStore(Request $request)
    {
        $type = $request->input('type');

        $count = 0;
        // 批量上传在本次进行改版，一个箱子可以允许有多条商品，那么就可能存在上传到一半出现异常中断的情况
        // 基于上面的考量，这里加上事务回滚机制
        DB::transaction(function () use ($type, $request, &$count) {
            try {
                if ($type == BulkOutboundOrder::TYPE_CUSTOMER_LABEL) {
                    $orderReader = new BulkOutboundOrderCustomerLabelReader();
                } elseif ($type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
                    $orderReader = new BulkOutboundOrderBillToThirdReader();
                } elseif ($type == BulkOutboundOrder::TYPE_TRANSFER) {
                    $orderReader = new BulkOutboundOrderTransferReader();
                } elseif ($type == BulkOutboundOrder::TYPE_VC) {
                    $orderReader = new BulkOutboundOrderVcReader();
                } else {
                    throw new LogicException("Unknown order type.");
                }
                $sheetsReader = new MutipleSheetReader($orderReader);
                Excel::import($sheetsReader, $request->file('file'));
                $count = $orderReader->getRowCount();
            } catch (\Exception $e) {
                throw new LogicException($e->getMessage());
            }
        });

        return $this->response([], '成功上传' . $count . '条订单信息');
    }

    public function changeState($id, Request $request)
    {
        /** @var BulkOutboundOrder $order */
        $order = $this->findOrder($id);
        $message = null;

        $eventName = $request->input('event');

        try {
            if ($eventName == 'confirm') {
                $order->confirm();
                $message = '确认成功';
            }

            // 退回草稿
            if ($eventName == 'cancel_confirm') {
                // 检查是不是temu订单
                $temuOrder = TemuQueryBulkBatchOrderList::where('bulk_outbound_order_id', $order->id)->exists();
                if ($temuOrder) {
                    throw new LogicException('大宗订单已经提交给TEMU，无法撤为草稿，请核对');
                }
                $order->runEvent('cancel_confirm');
                $message = '退回成功';
            }

            if ($eventName == 'confirm-sub-box') {
                $order->runEvent('confirm_sub_box');
                $message = '确认成功';
            }

            if ($eventName == 'confirm-packing-slip') {
                $order->checkPackingSlip();
                $order->runEvent('confirm_packing_slip');

                return $this->response(['redirect' => url('bulk.outbound-orders.index')]);
            }

            if ($eventName == 'revert-sub-box') {
                $order->runEvent('revert_sub_box');
                $message = '已请求重新分箱';
            }

            // 自提增加client 端确认 tracking
            if ($eventName == 'confirm-tracking') {
                $count = 0;
                foreach ($order->deliveries()->get() as $deliveryIndex => $delivery) {
                    if ($delivery->isCustomChannel()) {
                        $bool = $delivery->boxes->every(function ($value, $key) {
                            return $value->tracking_no;
                        });
                        if ($bool) {
                            $count++;
                        }
                    }
                }

                if (count($order->deliveries) == $count) {
                    $order->runEvent('confirm_tracking');
                    $message = '已确认tracking';
                } else {
                    throw new LogicException('请确认所有箱子tracking已上传');
                }
            }
        } catch (UserStatementException | LogicException | Exception $e) {
            return $this->response([], $e->getMessage(), 400);
        }

        return $this->response([], $message);
    }

    public function uploadPackingSlip($id)
    {
        $order = $this->findOrder($id);

        return $this->response(['order' => $order]);
    }

    public function getPackingSlip($id)
    {
        $delivery = BulkOutboundOrderDelivery::find($id);
        $res_filepath = storage_path('/labels/');

        $res_filepath = $res_filepath . \auth()->id() . "_" . $delivery->third_part_order_id . ".zip";

        $file_basename = basename($res_filepath);

        $file_filesize = filesize($res_filepath);
        $file = fopen($res_filepath, "r");
        Header("Content-type: application/octet-stream");
        Header("Accept-Ranges: bytes");
        Header("Accept-Length: " . $file_filesize);
        Header("Content-Disposition: attachment; filename=" . $file_basename);
        echo fread($file, $file_filesize);
    }

    /**
     * @throws LogicException
     */
    public function exportSubBoxes($id)
    {
        $order = BulkOutboundOrder::find($id);

        $data = [];
        foreach ($order->boxes as $key => $box) {
            foreach ($box->items as $k => $item) {
                if ($k == 0) {
                    $packingMaterial = $box->packingMaterial;
                    $row['boxId'] = $key + 1;
                    $row['weight'] = $box->weight;
                    $row['tracking'] = $box->tracking_no;
                    $row['length'] = !empty($packingMaterial) ? $packingMaterial->length : '';
                    $row['width'] = !empty($packingMaterial) ? $packingMaterial->width : '';
                    $row['height'] = !empty($packingMaterial) ? $packingMaterial->height : '';
                } else {
                    $row['boxId'] = '';
                    $row['weight'] = '';
                    $row['tracking'] = '';
                }

                $row['barCode'] = $item->commodity->barCode;
                $row['SKU'] = $item->commodity->SKU;
                $row['count'] = $item->count;

                $data[] = $row;
            }
        }
        $startTime = date('Y-m-d H:i:s', time());
        //创建任务
        $dataRedis['exportName'] = $order->orderId . BulkOutboundOrderBoxExcelWriter::$name;
        $dataRedis['list'] = (new BulkOutboundOrderBoxWriter($data, $order->orderId . $dataRedis['exportName'] . 'csv'))->toDataArray();
        try {
            /** @var AdminUser|null $user */
            $user = \Auth::user();
            $makeData = BulkOutboundOrderBoxExcelWriter::makeNew(
                [SnowflakeService::getInstance()->snowflake->id()],
                $user,
                [
                    'taskHash'    => [
                        'orderId'   => $order->orderId,
                        'id'                 => $id,
                    ],
                    'concurrency' => BulkOutboundOrderBoxExcelWriter::$concurrency,
                ],
                $startTime
            );
            $dataRedis['id'] = $makeData->getModelId();
            // 抛入异步服务处理excel导出
            $res = (new AsyncTaskService())
                ->redisLPush(BulkOutboundOrderBoxExcelWriter::TYPE, $dataRedis);
            return $this->response([
                'res' => $res,
                'taskName' => $dataRedis['exportName'],
                'id' => $makeData->getModelId()]);
        } catch (LogicException | Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Feishu::sendNotifyText(
                BulkOutboundOrderBoxExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                Feishu::LEVEL_WARN
            );
            Helper::writeLog('async_excel_writer_log', $message);
            throw new LogicException($e->getMessage());
        }
    }

    public function lackLabelOrders(Request $request)
    {
        $onlyCount = 1 == $request->input('onlyCount') ? true : false;
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $user = Auth::user();
        $orderTypes = [BulkOutboundOrder::TYPE_CUSTOMER_LABEL];

        $query = BulkOutboundOrder::query()
            ->where('user_id', $user->id)
            ->where('warehouse_id', $warehouseId)
            ->whereIn('type', $orderTypes)
            ->whereHas('boxes', function ($boxQuery) {
                $boxQuery->whereNull('label_image_url');
            });
        $query->setEagerLoads([]);
        if ($onlyCount) {
            return $this->response(['total' => $query->count()]);
        }

        /** @var Collection $orders */
        $orders = $query->orderBy('created_at', 'desc')
            ->paginate(request('perPage', 50));
        if ($orders->isNotEmpty()) {
            $hiddenAttribute = [
                'transport_meta', //有些order在这里有大量数据
                'price_table',
                'state_table',
                'addtion_price_table',
                'actions',
            ];
            $orders->makeHidden($hiddenAttribute);
        }
        foreach ($orders as $order) {
            $order->makeCachedTrackings();
            $order->trackings = rtrim($order->cached_trackings, '; ');
        }

        return $this->response($orders);
    }
}
