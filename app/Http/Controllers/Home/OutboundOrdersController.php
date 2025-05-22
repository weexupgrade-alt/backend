<?php

namespace App\Http\Controllers\Home;

use App\AdminUser;
use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\Http\Controllers\Traits\PrintAction;
use App\Http\Requests\Home\OutboundOrdersController\BatchPickingSlipsRequest;
use App\Http\Requests\Home\OutboundOrdersController\BatchRevertRequest;
use App\Http\Requests\Home\OutboundOrdersController\ChangeStateRequest;
use App\Http\Requests\Home\OutboundOrdersController\CommodityAvailableStockRequest;
use App\Http\Requests\Home\OutboundOrdersController\EditRequest;
use App\Http\Requests\Home\OutboundOrdersController\IndexRequest;
use App\Http\Requests\Home\OutboundOrdersController\LackLabelOrdersRequest;
use App\Http\Requests\Home\OutboundOrdersController\RemarkSaveRequest;
use App\Http\Requests\Home\OutboundOrdersController\ShowRequest;
use App\Http\Requests\Home\OutboundOrdersController\SpreadBatchConfirmRequest;
use App\Http\Requests\Home\OutboundOrdersController\SpreadBatchDeleteRequest;
use App\Http\Requests\OutboundOrderRequest;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\PackingMaterial;
use App\Scopes\OutboundOrderTypeScope;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderBillToThirdReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderCustomerLabelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderTransferReader;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Outbound\OutboundOrderBoxExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Outbound\OutboundOrdersClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Outbound\OutboundOrdersExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Outbound\OutboundOrderBoxWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Outbound\OutboundOrderWriter;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\Business\BackendTask\BTaskOutboundOrdersDelete;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\ShippingChannel;
use App\ShippingOrder;
use App\Warehouse;
use App\WarehouseStorage;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OutboundOrdersController extends BaseController
{
    use PrintAction;

    protected $baseQuery;

    public function __construct()
    {
        parent::__construct();
        $this->middleware(function ($request, $next) {
            $this->baseQuery = OutboundOrder::query()->withoutGlobalScope(OutboundOrderTypeScope::class)
                ->where('user_id', $this->user->id);
            return $next($request);
        });

        view()->share('routeNameSpace', 'home.outbound-orders');
    }

    protected function getResourceQuery()
    {
        return $this->baseQuery;
    }

    public function edit($id, EditRequest $request)
    {
        $order = $this->baseQuery->with([
            'items',
            'shipTo',
            'items.commodity',
            'boxes',
        ])
            ->find($id);

        return $this->response($order);
    }

    public function show($id, ShowRequest $request)
    {

        $order = $this->baseQuery->withTrashed()->find($id);

        if (!$order) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
        }

        if ($order->order_type == OutboundOrder::TYPE_OUTBOUND_ORDER) {
            // 小包需要的数据
            $order->load(['items.commodity', 'shipTo']);
            $order->getSortDetail();
            return $this->response($order->appendShowAttribute());
        } else {
            // 换成 BulkOutboundOrder
            $order = BulkOutboundOrder::withTrashed()->find($id);
            $order->load([
                'items.newBarcodes',
                'items.commodity.storageItems.box.container',
                'boxes.packingMaterial',
                'shipTo',
            ]);

            // 分页拿取箱子内的 items
            $order->boxesItemsBatch();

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
            // 去除delivery 里面的boxes 的数据量，boxes 相关的所有数据通过另外接口分页返回给前端
            unset($order['boxes']);
            return $this->response(['data' => ['order' => $order], 'meta' => compact('packingMaterials')]);
        }
    }

    public function batchRevert(BatchRevertRequest $request)
    {
        $ids = $request->input('ids');
        $orders = $this->baseQuery->whereIn('id', $ids)->get();

        $res = [
            'success' => 0,
            'fail' => 0,
        ];

        foreach ($orders as $order) {
            /**
             * @var OutboundOrder $order
             */
            if ($order->isBulkOrder()) {
                $order = BulkOutboundOrder::find($order->id);
            }
            if ($order->isState(OutboundOrder::STATE_WAITING_FOR_SORT) && !$order->isPlatformOrder()) {
                $order->runEvent('cancel_confirm');
                $res['success']++;
            } else {
                $res['fail']++;
            }
        }

        return $this->response(['meta' => $res]);
    }

    protected function dealCommonQueries(Request $request, bool $isQueryWarehouse, $createdAtOrder = 'desc') //NOSONAR
    {
        $queryMultiOrderId = $request->input('queryMultiOrderId');
        $currentState = $request->input('currentState');
        $queryChannel = $request->input('queryChannel');
        $queryDateRange = $request->input('queryDateRange');
        $queryRefNo = $request->input('queryRefNo');
        $queryTrackingStatus = $request->input('queryTrackingStatus', null);
        $queryIsMultiOrder = $request->input('queryIsMultiOrder');
        $queryContactName = $request->input('queryContactName');
        $SKU = $request->input('SKU');
        $orderType = $request->input('orderType');
        $isTransport = $request->input('isTransport');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $customChannel = $request->input('custom_channel', null);

        // 导出Excel时设置的参数
        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        $isOutOfStock = $request->input('isOutOfStock', null);
        if (is_numeric($isOutOfStock) && $isOutOfStock == 1) {
            $isOutOfStock = true;
        } elseif (is_numeric($isOutOfStock) && $isOutOfStock == 0) {
            $isOutOfStock = false;
        }
        // 精准查询移除时间限制
        $removeTime = false;

        $idIn = [0]; //放一个1占位
        $useIdIn = false;

        $ordersQuery = $this->baseQuery
            ->with(['items', 'shipTo'])
            ->orderBy('outbound_orders.created_at', $createdAtOrder)
            ->orderBy('id', 'desc');

        $ordersQuery->when($isTransport, function ($query) use ($isTransport) {
            return $query->where('is_transport', $isTransport);
        });

        // 如果传递了 customChannel ，则找到关联的 bulk_outbound_order_deliveries 记录，只筛选这些记录的订单
        $ordersQuery->when($customChannel !== null, function ($query) use ($customChannel) {
            return $query->where('custom_channel', $customChannel == 0 ? 0 : 1);
        });

        if ($ids && $exportExcel) {
            $ordersQuery->whereIn('id', explode(',', $ids));
            $removeTime = true;
        }

        if ($orderType) {
            $ordersQuery->where('order_type', $orderType);
        }

        if ($isQueryWarehouse) {
            $ordersQuery->where('warehouse_id', $warehouseId);
        }

        if ($SKU) {
            $querySkus = explode(',', $SKU);
            $commodities = Commodity::query()->select(['id', 'user_id'])
                ->whereIn('SKU', $querySkus)
                ->orWhereIn('barCode', $querySkus)
                ->get();
            if ($commodities->isNotEmpty()) {
                $ordersQuery->whereExists(function ($query) use ($commodities) {
                    $query->select(DB::raw(1))
                        ->from('order_items')
                        ->whereColumn('outbound_orders.id', 'order_items.orderable_id')
                        ->whereIn('order_items.commodity_id', $commodities->pluck('id'))
                        ->whereNull('order_items.deleted_at');
                });
            }
        }

        if ($queryChannel) {
            $ordersQuery->where('shipping_channel_key', $queryChannel);
        }

        // 订单的 items 中，只要 count 数量相加大于 1，就表示该订单是多订单
        if ($queryIsMultiOrder != null) {
            $ordersQuery->where('item_count', $queryIsMultiOrder == 'true' ? '>' : '=', 1);
        }

        if ($queryTrackingStatus) {
            $ordersQuery->where('outbound_orders.state', 'finished')
                ->where('delivery_info', $queryTrackingStatus);
        }

        // 默认时间查询范围
        $from = Carbon::now()->subMonths(3)->startOfDay();
        $to = Carbon::now()->endOfDay();
        $startDate = $from->toDateString();
        $endDate = $to->toDateString();

        if ($queryMultiOrderId) {
            $queryOrderIds = explode(',', $queryMultiOrderId);
            // 先提前找出订单，避免复杂的查询；
            $idIn = array_merge(OutboundOrder::withTrashed()->where('user_id', $this->user->id)
                ->whereIn('orderId', $queryOrderIds)
                ->orWhereIn('tracking_no', $queryOrderIds)
                ->orWhereIn('erp_order_id', $queryOrderIds)
                ->pluck('id')->toArray(), $idIn);

            $idIn = array_merge(OutboundOrderDeliveryBox::whereIn('tracking_no', $queryOrderIds)
                ->pluck('order_id')
                ->toArray(), $idIn);

            $useIdIn = true;
            $removeTime = true;
        }

        if ($queryRefNo) {
            $queryRefNos = explode(",", $queryRefNo);
            $idIn = array_merge(
                OutboundOrder::withTrashed()->where('user_id', $this->user->id)
                    ->whereIn('ref_no', $queryRefNos)
                    ->orWhereIn('reference_1', $queryRefNos)
                    ->orWhereIn('reference_2', $queryRefNos)
                    ->pluck('id')
                    ->toArray(),
                $idIn
            );
            $useIdIn = true;

            $removeTime = true;
        }

        if ($queryContactName) {
            $useIdIn = true;
            $idIn = array_merge(OutboundOrder::withTrashed()->where('user_id', $this->user->id)->whereHas('shipTo', function ($query) use ($queryContactName) {
                $query->where('contact_name', $queryContactName);
            })->pluck('id')->toArray(), $idIn);
            $removeTime = true;
        }

        if (!$removeTime) {
            if ($queryDateRange) {
                [$startDate, $endDate] = explode(' - ', $queryDateRange);
                $from = Carbon::parse($startDate)->startOfDay();
                $to = Carbon::parse($endDate)->endOfDay();
                if ($from->copy()->endOfDay()->diffInMonths($to) > 3) {
                    throw new LogicException(Helper::trans('outbound-orders.deal-common-queries.time-range-exceeded'));
                }
            }
            $ordersQuery->whereBetween('outbound_orders.created_at', [$from, $to]);
        }

        if ($currentState == 'confirmed') {
            $ordersQuery->confirmed();
        } else {
            if ($currentState == 'deleted') {
                $ordersQuery->withTrashed()->whereNotNull('outbound_orders.deleted_at');
            } else {
                if ($currentState) {
                    $ordersQuery->where('outbound_orders.state', $currentState);
                } else {
                    $ordersQuery->withTrashed();
                }
            }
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

        $returnParams = [
            'startDate' => $startDate,
            'endDate' => $endDate,
        ];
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
        $queryDateRange = $request->input('queryDateRange');

        $isQueryWarehouse = false;
        if (!$exportExcel || ($exportExcel && !$ids)) {
            $isQueryWarehouse = true;
        }
        list($ordersQuery, $qParams, $removeTime) = $this->dealCommonQueries($request, $isQueryWarehouse);
        $ordersQuery->with(['items.commodity', 'shipTo', 'boxes', 'boxes.packingMaterial', 'boxes.items.commodity', 'hasManyItems.commodity']);

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            // 导出范围与查询范围统一为3个月内
            if (!$queryDateRange && !$removeTime) {
                $to = \now()->endOfDay();
                $from = $to->copy()->addMonths(-3)->startOfDay();
                $ordersQuery->whereBetween('outbound_orders.created_at', [$from, $to]);
            }
            $user = Auth::user();
            $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            $dataRedis['exportName'] = OutboundOrdersExcelWriter::getExcelName($user->id, $warehouse->code);
            $dataRedis['list'] = (new OutboundOrderWriter(
                $ordersQuery->with('warehouse')->get(),
                $dataRedis['exportName']
            ))->toDataArray();
            try {
                $makeData = OutboundOrdersClientExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [
                            'queryMultiOrderId' => $request->input('queryMultiOrderId'),
                            'queryState' => $request->input('queryState'),
                            'queryChannel' => $request->input('queryChannel'),
                            'queryShopName' => $request->input('queryShopName'),
                            'queryIsMultiOrder' => $request->input('queryIsMultiOrder'),
                            'queryDateRange' => $request->input('queryDateRange'),
                            'queryRefNo' => $request->input('queryRefNo'),
                            'SKU' => $request->input('SKU'),
                        ],
                        'concurrency' => OutboundOrdersClientExcelWriter::$concurrency,
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $res = (new AsyncTaskService())->redisLPush(OutboundOrdersClientExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    OutboundOrdersClientExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new \App\Exceptions\LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
            }
        }

        $pagination = $this->paginate(
            $ordersQuery,
            request('page', 1),
            request('perPage', 20),
            [
                'fule_rate',
                'service_charge_rate',
                'price_table',
                'prices_table',
                'has_volume_weight',
                'label_image_url',
                'transport_meta', //有些order在这里有大量数据
                'price_table',
                'state_table',
                'addtion_price_table',
            ]
        );
        $orders = $pagination->getCollection();
        foreach ($orders as $order) {
            // 转化为前端使用的格式
            $order->trackings = $order->trackings(true, 2);
            $order->skus = $order->getCachedSkus(true, 2);

            $references = [];
            $references[] = ["reference_1" => $order->reference_1, "reference_2" => $order->reference_2];
            $order->has_custom_channel = $order->isCustomChannel();
            $order->references = $references;
        }
        $pagination->setCollection($orders);
        return $this->response($pagination);
    }


    public function spreadBatchConfirm(SpreadBatchConfirmRequest $request)
    {
        $serviceClass = BTaskOutboundOrdersConfirm::class;

        $specificIds = $request->input('specificIds', null);
        if ($specificIds && strlen($specificIds) > 1) {
            $specificIds = explode(',', $specificIds);
            if (count($specificIds) < 2) {
                throw new LogicException(Helper::trans('outbound-orders.spread-batch-confirm.page-error'));
            }
            if (count($specificIds) > 50) {
                throw new LogicException(Helper::trans('outbound-orders.spread-batch-confirm.max-items-exceeded'));
            }
            return $this->subSpreadBatchConfirm($request, $serviceClass, $specificIds);
        }

        //只有草稿状态的订单可以确认。
        $currentState = $request->input('currentState');
        if (!$currentState || OutboundOrder::STATE_DRAFT !== $currentState) {
            throw new LogicException(Helper::trans('outbound-orders.spread-batch-confirm.invalid-state'));
        } else {
            //只选择草稿状态的订单
            $request->merge(['currentState' => OutboundOrder::STATE_DRAFT]);
            return $this->subSpreadBatchConfirm($request, $serviceClass);
        }
    }

    /**
     * @param Request $request
     * @param $serviceClass
     * @return JsonResponse
     */
    protected function subSpreadBatchConfirm(Request $request, $serviceClass, $specificIds = [])
    {
        $search = $request->all();  //目前仅仅是为了记录在task中，和实际搜索无关。

        if (count($specificIds) > 0) { //如果是指定了一批ID，那么就直接按它们来生成任务
            $service = $serviceClass::makeNew($specificIds, Auth::user(), ['search' => $search]);
            $service->dispatch();
            $totalTargetNum = $service->getTotalTargetNum();
            return $this->response(['totalTargetNum' => $totalTargetNum]);
        }

        $preCheck = $request->input('preCheck', true);
        $isQueryWarehouse = true;
        // 跨页批量确认时按创建时间从早到晚的顺序处理
        $createAtOrder = 'asc';
        list($query, $qParams) = $this->dealCommonQueries($request, $isQueryWarehouse, $createAtOrder);
        // 限制批量跨页确认的最大订单数量为 $maxTargetsNum
        $query->limit($serviceClass::$maxTargetsNum);
        $query->setEagerLoads([]);

        $serviceClass::validTargetsQuery($query);
        $specificMsg = '';

        if ($preCheck) { //预检，只是返回可执行的单位的总数
            $totalTargetNum = $query->count();
            if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
                throw new LogicException(Helper::trans('outbound-orders.spread-batch-confirm.targets-exceeded', ['total' => $totalTargetNum]));
            }
        } else { //放入后台异步任务执行
            $originTargetList = $query->select(['id', 'shipping_channel_key'])->get();
            $totalTargetNum = 0;
            $serviceList = [];

            DB::transaction(function () use ($serviceClass, $originTargetList, &$totalTargetNum, &$specificMsg, $search, &$serviceList) {
                $targetOsm = [];
                $targetNotOsm = [];
                // 去掉渠道显性判断 ZIPTO_EXP 7. 筛选 osm 渠道 keys
                // 去掉渠道显性判断 ZIPTO_EXP_PLUS 6. 筛选 osm 渠道 keys
                // $osmChannels = ['ZIPTO_EXP', 'ZIPTO_EXP_PLUS'];
                foreach ($originTargetList as $_oriTarget) {
                    /** @var ShippingChannel $shippingChannel */
                    $shippingChannel = $_oriTarget->getShippingChannel();
                    if ($shippingChannel && $shippingChannel->isOsmChannel()) { /** @phpstan-ignore-line */
                        $targetOsm[] = $_oriTarget->id;
                    } else {
                        $targetNotOsm[] = $_oriTarget->id;
                    }
                }

                $taskHasSplited = false;
                if (count($targetOsm) > 0 && count($targetNotOsm) > 0) {
                    $specificMsg = Helper::trans('outbound-orders.sub-spread-batch-confirm.task-split-success');
                    $taskHasSplited = true;
                    Helper::WriteLog(BackendTaskService::$logFile, 'outbound order split tasks for confirm:osmCount=' . count($targetOsm) . ' | notCount=' . count($targetNotOsm));
                }

                if (count($targetNotOsm) > 0) {
                    $taskParams = ['search' => $search];
                    $taskHasSplited && $taskParams['taskName'] = Helper::trans('outbound-orders.sub-spread-batch-confirm.batch-confirm-task-1');
                    $notOsmService = $serviceClass::makeNew($targetNotOsm, $this->user, $taskParams);
                    $totalTargetNum += $notOsmService->getTotalTargetNum();
                    $serviceList[] = [
                        'srv' => $notOsmService,
                        'specQueue' => null,
                    ];
                }
                if (count($targetOsm) > 0) {
                    $taskParams = ['search' => $search];
                    if ($taskHasSplited) {
                        $taskParams['taskName'] = Helper::trans('outbound-orders.sub-spread-batch-confirm.batch-confirm-task-2');
                        $taskParams['isSubsequenceTask'] = true; // 指定这是分割出来的跟随任务
                    }
                    $osmService = $serviceClass::makeNew($targetOsm, $this->user, $taskParams);
                    $totalTargetNum += $osmService->getTotalTargetNum();
                    $serviceList[] = [
                        'srv' => $osmService,
                        'specQueue' => 'backend_task_osm',
                    ];
                }
            });
            // 事务成功再分配队列
            foreach ($serviceList as $_v) {
                if (!empty($_v['specQueue'])) {
                    $_v['srv']->dispatch($_v['specQueue']);
                } else {
                    $_v['srv']->dispatch();
                }
            }
        }

        return $this->response(['totalTargetNum' => $totalTargetNum, 'specificMsg' => $specificMsg]);
    }

    public function spreadBatchDelete(SpreadBatchDeleteRequest $request)
    {
        //只有某些状态的订单可以作废。
        //如果用户没有选定任何一种可作废的状态，直接返回0。（前端也应该判断是否出现按钮）
        $currentState = $request->input('currentState');
        if (!$currentState || !in_array($currentState, OutboundOrder::canDeleteStates())) {
            throw new LogicException(Helper::trans('outbound-orders.spread-batch-delete.invalid-state'));
        } else {
            return $this->spreadBatchCommonDeal($request, BTaskOutboundOrdersDelete::class);
        }
    }

    /**
     * @param Request $request
     * @param $serviceClass
     * @return JsonResponse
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
                throw new LogicException(Helper::trans('outbound-orders.spread-batch-delete.targets-exceeded', ['total' => $totalTargetNum]));
            }
        } else { //放入后台异步任务执行
            $originTargets = $query->pluck('id')->all();
            $service = $serviceClass::makeNew($originTargets, $this->user, ['search' => $search]);
            $service->dispatch();
            $totalTargetNum = $service->getTotalTargetNum();
        }

        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }

    private function getShippingChannelMeta($shippingChannelKey, $orderData)
    {
        $shippingChannelMeta = null;

        if (!empty($shippingChannelKey)) {
            $shippingChannel = ShippingChannel::get($shippingChannelKey, true);

            if (!$shippingChannel) {
                throw new LogicException(Helper::trans('exceptions.invalid-shipping-channel', ['key' => $shippingChannelKey]));
            }

            if ($shippingChannel->getSigconPrice()) {
                $shippingChannelMeta = ['service' => ShippingChannel::SERVICE_DELCON];

                if (isset($orderData['is_sigcon']) && $orderData['is_sigcon']) {
                    $shippingChannelMeta = ['service' => ShippingChannel::SERVICE_SIGCON];
                }
            }

            $shippingChannel->validateMeta($shippingChannelMeta);
        }

        return $shippingChannelMeta;
    }

    public function update(OutboundOrderRequest $request, $id)
    {
        $order = $this->baseQuery->find($id);

        if (!$order) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
        }

        if ($order->order_type == OutboundOrder::TYPE_OUTBOUND_ORDER) {
            if ($order->state != OutboundOrder::STATE_DRAFT) {
                throw new LogicException(Helper::trans('outbound-orders.update.invalid-state'));
            }
            $addressData = $request->json('consigneeAddress');
            $items = $request->json('items');
            $orderData = $request->only([
                'ref_no',
                'shop_name',
                'package_type',
                'shipping_channel_key',
                'is_sigcon', // 是否要求签收 dhl: service -> 'DELCON', 'SIGCON'
                'remark',
                'is_package'
            ]);
            $packageType = $request->json('package_type');
            if ($packageType && !OutboundOrder::isValidPackageTypes($packageType)) {
                throw new LogicException(Helper::trans('outbound-orders.update.invalid-package-type'));
            }

            DB::transaction(function () use ($orderData, $items, $addressData, $order) {
                $shippingChannelKey = $orderData['shipping_channel_key'];
                $userId = \auth()->id();
                $warehouseId = Auth::user()->default_warehouse;

                $shippingChannel = ShippingChannel::get(
                    $shippingChannelKey,
                    $userId,
                    $warehouseId,
                    true
                );
                $shippingChannelMeta = $this->getShippingChannelMeta($shippingChannelKey, $orderData);
                // 校验仓库是否可用该渠道
                WarehouseShippingChannel::checkWarehouseBindChannelValid($order->warehouse_id, $shippingChannelKey);

                $orderData = array_merge($orderData, [
                    'shipping_channel_meta' => $shippingChannelMeta,
                    'is_package' => isset($orderData['package_type']) && $orderData['package_type'] != null ? true : false
                ]);

                $order->update($orderData);
                $order->shipTo->update($addressData);

                $order->items()->each(function ($item) {
                    $item->delete();
                });

                foreach ($items as $item) {
                    $id = $item['key'];
                    $count = $item['count'];

                    $orderItem = new OrderItem();
                    $orderItem->commodity_id = $id;
                    $orderItem->count = $count;

                    $order->items()->save($orderItem);
                }
                if ($shippingChannel) {
                    $shippingChannel->verifyOrderShippingLimits($order);
                }
            });
        } else {
            // 大宗订单的更新
            $order = BulkOutboundOrder::find($id);
            $this->validate($request, [
                'warehouseId' => 'integer|max:999999999999999999',
                'refNo' => 'string|max:255',
            ]);

            $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
            $isTransport = $request->input('isTransport', false);
            $billThirdParty = $request->json('billThirdParty', []);
            $refNo = $request->input('refNo');
            $items = $request->json('items');
            $tracking_no = $request->json('tracking_no');
            $label_image_url = $request->json('label_image_url');
            $label_image_base64 = $request->json('label_image_base64');
            $package_type = $request->json('package_type');
            $packing_slip_url = $request->json('packing_slip_url', null);
            $boxes = $request->json('boxes'); // 转运会传
            $commodities = $request->json('commodities');
            $formData = $request->json('formData');
            $ship_from = $request->json('ship_from');
            $ship_to = $request->json('ship_to');
            $reference_1 = $request->json('reference_1');
            $reference_2 = $request->json('reference_2');
            $shipping_channel_key = $request->json('shipping_channel_key');

            if ($order->state != BulkOutboundOrder::STATE_DRAFT) {
                throw new LogicException(Helper::trans('outbound-orders.update.state-draft-required'));
            }

            DB::transaction(function () use ($ship_from, $ship_to, $shipping_channel_key, $reference_2, $tracking_no, $items, $label_image_url, $label_image_base64, $package_type, $packing_slip_url, $boxes, $commodities, $reference_1, $formData, $warehouseId, $billThirdParty, $isTransport, $refNo, $order) {
                $order->setBillThirdPartyInOrder($billThirdParty);

                $order->is_transport = $isTransport;
                $order->warehouse_id = $warehouseId;
                $order->ref_no = $refNo;

                $order->transport_meta = $isTransport ? [['boxes' => $boxes]] : null; // 会根据 transport_meta 这里的信息，来去找到对应的头程箱子：参见： transportEntryBoxes 方法

                $order->save();

                $order->boxes()->each(function ($box) {
                    $box->delete();
                });
                $order->items()->each(function ($item) {
                    $item->delete();
                });

                if ($order->order_type == BulkOutboundOrder::TYPE_CUSTOMER_LABEL) {
                    $order->createCustomerLabelOrderFromData([
                        'items' => $items,
                        'tracking_no' => $tracking_no,
                        'label_image_url' => $label_image_url,
                        'label_image_base64' => $label_image_base64,
                        'package_type' => $package_type,
                        'packing_slip_base64' => null,
                        'reference_1' => $reference_1,
                        'packing_slip_url' => $packing_slip_url
                    ]);
                } elseif ($order->order_type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
                    $order->createBillToThirdOrderFromData([
                        'ship_to' => $ship_to,
                        'ship_from' => $ship_from,
                        'reference_1' => $reference_1,
                        'reference_2' => $reference_2,
                        'shipping_channel_key' => $shipping_channel_key,
                        'packing_slip_url' => $packing_slip_url,
                        'package_type' => $package_type,
                        'items' => $items,
                    ]);
                } else {
                    $order->createOrderFromData($commodities, $boxes, $formData, $order->is_transport);
                }
            });
        }
        return $this->response();
    }

    public function duplicate(Request $request, $id)
    {
        $originOrder = OutboundOrder::find($id);

        if (!$originOrder) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
        }

        if (!$originOrder->canDuplicate()) {
            throw new LogicException(Helper::trans('outbound-orders.duplicate.unsupported-order-type', ['type' => $originOrder->order_type]));
        }

        if ($originOrder->isSmallOrder()) {
            // 小包出库单包含TEMU订单不能重发(包含已删除的)
            if ($originOrder->temuBatchOrder()->withTrashed()->exists()) {
                throw new LogicException(Helper::trans('outbound-orders.duplicate.order-sent-to-temu'));
            }
        } else {
            if ($originOrder->temuBulkBatchOrder()->withTrashed()->exists()) {
                throw new LogicException(Helper::trans('outbound-orders.duplicate.order-sent-to-temu'));
            }
        }
        try {
            switch ($originOrder->order_type) {
                case OutboundOrder::TYPE_OUTBOUND_ORDER:
                    $originOrder = OutboundOrder::find($originOrder->id);
                    $this->duplicateOutboundOrder($originOrder);
                    break;
                case OutboundOrder::TYPE_BILL_TO_THIRD:
                    $originOrder = BulkOutboundOrder::find($originOrder->id);
                    $this->duplicateBillToThirdOrder($originOrder);
                    break;
                case OutboundOrder::TYPE_TRANSFER:
                    $originOrder = BulkOutboundOrder::find($originOrder->id);
                    $this->duplicateTransferOrder($originOrder);
                    break;
                default:
                    throw new LogicException(Helper::trans('outbound-orders.duplicate.unsupported-order-type') . $originOrder->order_type);
            }
            return $this->response();
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        }
    }

    public function duplicateOutboundOrder(OutboundOrder $originOrder)
    {
        DB::transaction(function () use ($originOrder) {
            $orderData = [
                'state' => OutboundOrder::STATE_DRAFT,
                'user_id' => $originOrder->user_id,
                'order_type' => $originOrder->order_type,
                'warehouse_id ' => $originOrder->warehouse_id,
                //same as create
                'ref_no' => $originOrder->ref_no,
                'shop_name' => $originOrder->shop_name,
                'package_type' => $originOrder->package_type,
                'shipping_channel_key' => $originOrder->shipping_channel_key,
                'remark' => $originOrder->remark,
                'is_package' => $originOrder->is_package,
            ];

            $order = new OutboundOrder($orderData);
            $order->save();

            //地址
            $newAddress = $originOrder->shipTo->replicate();
            $newAddress->orderable_id = $order->id;
            $newAddress->is_residence = 0;
            $newAddress->save();

            //订单明细
            foreach ($originOrder->items as $origin_item) {
                $item = $origin_item->replicate([
                    'lock_status'
                ]);
                $item->orderable_id = $order->id;
                $item->save();
            }
        });
    }

    public function duplicateBillToThirdOrder(BulkOutboundOrder $originOrder)
    {
        DB::transaction(function () use ($originOrder) {
            $orderData = [
                'state' => BulkOutboundOrder::STATE_DRAFT,
                'user_id' => $originOrder->user_id,
                'order_type' => $originOrder->order_type,
                'warehouse_id ' => $originOrder->warehouse_id,
                //same as create
                'ref_no' => $originOrder->ref_no,
                'is_transport' => $originOrder->is_transport,
                'label_image_url' => null,
                'tracking_no' => null,
                'package_type' => $originOrder->package_type,
            ];

            $order = new BulkOutboundOrder($orderData);
            $order->setBillThirdPartyInOrder([
                'bill_third_party_account' => $originOrder->bill_third_party_account,
                'bill_third_party_postal_code' => $originOrder->bill_third_party_postal_code,
            ]);
            $order->save();

            $items = [];
            foreach ($originOrder->items as $item) {
                $items[] = [
                    'id' => $item->commodity_id,
                    'count' => $item->count,
                ];
            }

            // 如果之前不是系统生成的 reference_2，则新订单的 reference_2 采用原来订单的值
            $reference_2 = null;
            if (!Helper::isGeneratedReference2($originOrder->reference_2, $originOrder->user_id, $originOrder->order_type)) {
                $reference_2 = $originOrder->reference_2;
            }

            $shipTo = $originOrder->shipToAddress();
            $order->createBillToThirdOrderFromData([
                'ship_from' => [
                    "contact_name" => $order->ship_from ? $order->ship_from['contact_name'] : null,
                    "phone" => $order->ship_from ? $order->ship_from['phone'] : null,
                ],
                'items' => $items,
                'ship_to' => [
                    'street1' => $shipTo->street1,
                    'street2' => $shipTo->street2,
                    'country' => $shipTo->country,
                    'email' => $shipTo->email,
                    'postal_code' => $shipTo->postal_code,
                    'state' => $shipTo->state,
                    'city' => $shipTo->city,
                    'phone' => $shipTo->phone,
                    'contact_name' => $shipTo->contact_name,
                ],
                'reference_1' => $originOrder->reference_1,
                'reference_2' => $reference_2,
                'warehouseId' => $originOrder->warehouse_id,
                'shipping_channel_key' => $originOrder->shipping_channel_key,
            ]);
        });
    }

    public function duplicateTransferOrder(BulkOutboundOrder $originOrder)
    {
        DB::transaction(function () use ($originOrder) {

            $order = new BulkOutboundOrder();
            $order->is_transport = $originOrder->is_transport;
            $order->order_type = $originOrder->order_type;
            $order->warehouse_id = $originOrder->warehouse_id;
            $order->user_id = $originOrder->user_id;
            $order->save();

            $commoditiyData = [];

            foreach ($originOrder->items as $item) {
                $itemData = [
                    'id' => $item->commodity_id,
                    'count' => $item->count,
                    'newBarcodes' => null
                ];
                foreach ($item->newBarcodes as $newBarcode) {
                    $itemData['newBarcodes'][] = [
                        'new_barcode' => $newBarcode->new_barcode,
                        'count' => $newBarcode->count
                    ];
                }
                $commoditiyData[] = $itemData;
            }

            $shipTo = $originOrder->shipToAddress();
            $formData = [
                'consigneeAddress' => [
                    'street1' => $shipTo->street1,
                    'street2' => $shipTo->street2,
                    'country' => $shipTo->country,
                    'postal_code' => $shipTo->postal_code,
                    'state' => $shipTo->state,
                    'city' => $shipTo->city,
                    'company_name' => $shipTo->company_name,
                ],
                'reference_1' => $order->reference_1,
                'reference_2' => null,
                'warehouse_code' => $order->warehouse_code,
                'sub_box_type' => $order->sub_box_type == 1,
                'third_part_order_id' => $order->third_part_order_id,
            ];

            // 防御性编程，批量中转订单一般都是自动生成
            // 如果之前不是系统生成的 reference_2，则新订单的 reference_2 采用原来订单的值
            if (!Helper::isGeneratedReference2($originOrder->reference_2, $originOrder->user_id, $originOrder->order_type)) {
                $formData['reference_2'] = $originOrder->reference_2;
            }

            $order->createOrderFromData($commoditiyData, [], $formData, $originOrder->is_transport);
        });
    }

    public function store(OutboundOrderRequest $request)
    {
        $orderType = $request->json('orderType');

        // 首先要接收 type 参数， 判断是创建小包还是大宗
        if (ShippingOrder::getModelByType($orderType) == OutboundOrder::class) {
            $addressData = $request->json('consigneeAddress');
            $items = $request->json('items');
            $orderData = $request->only([
                'ref_no',
                'shop_name',
                'package_type',
                'shipping_channel_key',
                'is_sigcon', // 是否要求签收 dhl: service -> 'DELCON', 'SIGCON'
                'remark',
                'order_type'
            ]);

            $packageType = $request->json('package_type');
            if ($packageType && !OutboundOrder::isValidPackageTypes($packageType)) {
                throw new LogicException(Helper::trans('outbound-orders.update.invalid-package-type'));
            }

            DB::transaction(function () use ($orderData, $items, $addressData, $orderType) {
                $shippingChannelKey = $orderData['shipping_channel_key'];
                $userId = \auth()->id();
                $warehouseId = Auth::user()->default_warehouse;
                $shippingChannel = null;

                $shippingChannel = null;
                if (!empty($shippingChannelKey)) {
                    $shippingChannel = ShippingChannel::get(
                        $shippingChannelKey,
                        $userId,
                        $warehouseId,
                        true
                    );

                    if (!$shippingChannel) {
                        throw new LogicException(Helper::trans('exceptions.invalid-shipping-channel', ['key' => $shippingChannelKey]));
                    }

                    // 校验仓库是否可用该渠道
                    WarehouseShippingChannel::checkWarehouseBindChannelValid($warehouseId, $shippingChannel->getAttribute('key'));

                    $shippingChannelMeta = null;

                    if ($shippingChannel->getSigconPrice()) {
                        $shippingChannelMeta = ['service' => ShippingChannel::SERVICE_DELCON];

                        if (isset($orderData['is_sigcon']) && $orderData['is_sigcon']) {
                            $shippingChannelMeta = ['service' => ShippingChannel::SERVICE_SIGCON];
                        }
                    }

                    $shippingChannel->validateMeta($shippingChannelMeta);
                }

                $orderData = array_merge($orderData, [
                    'warehouse_id' => $warehouseId,
                    'shipping_channel_meta' => $shippingChannelMeta,
                    'order_type' => $orderType,
                    'is_package' => isset($orderData['package_type']) && $orderData['package_type'] != null ? true : false
                ]);

                $order = new OutboundOrder($orderData);

                $order->user_id = $userId;
                $order->save();

                $address = new OrderAddress($addressData);
                $order->shipTo()->save($address);

                foreach ($items as $item) {
                    $commodity = Commodity::where('id', $item['key'])->where('user_id', $userId)->first();
                    if (!$commodity) {
                        throw new LogicException(Helper::trans('outbound-orders.store.commodity-not-found'));
                    }
                    $orderItem = new OrderItem();
                    $orderItem->commodity_id = $item['key'];
                    $orderItem->count = $item['count'];

                    $order->items()->save($orderItem);
                }
                if ($shippingChannel != null) {
                    $shippingChannel->verifyOrderShippingLimits($order);
                }
            });
            return $this->response();
        } else {
            $this->validate($request, [
                'warehouseId' => 'integer|max:999999999999999999',
                'refNo' => 'string|max:255',
            ]);

            $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
            $isTransport = $request->input('isTransport', false);
            $billThirdParty = $request->json('billThirdParty', []);
            $refNo = $request->input('refNo');
            $items = $request->json('items');
            $tracking_no = $request->json('tracking_no');
            $label_image_url = $request->json('label_image_url');
            $label_image_base64 = $request->json('label_image_base64');
            $package_type = $request->json('package_type');
            $packing_slip_url = $request->json('packing_slip_url', null);
            $boxes = $request->json('boxes'); // 转运会传
            $commodities = $request->json('commodities');
            $formData = $request->json('formData');
            $reference_1 = $request->json('reference_1');
            $reference_2 = $request->json('reference_2');
            $shipping_channel_key = $request->json('shipping_channel_key');
            $ship_to = $request->json('ship_to');
            $ship_from = $request->json('ship_from');

            if (is_null($orderType) || !in_array($orderType, BulkOutboundOrder::supportOrderTypes())) {
                throw new LogicException(Helper::trans('outbound-orders.store.unknown-order-type'));
            }

            DB::transaction(function () use ($tracking_no, $items, $label_image_url, $label_image_base64, $package_type, $packing_slip_url, $boxes, $commodities, $reference_1, $reference_2, $shipping_channel_key, $ship_to, $ship_from, $formData, $warehouseId, $billThirdParty, $isTransport, $refNo, $orderType) {
                $order = new BulkOutboundOrder();

                $order->setBillThirdPartyInOrder($billThirdParty);

                $order->is_transport = $isTransport;
                $order->order_type = $orderType;
                if ($isTransport) {
                    $order->transport_meta = [['boxes' => $boxes]]; // 会根据 transport_meta 这里的信息，来去找到对应的头程箱子：参见： transportEntryBoxes 方法
                }

                $order->warehouse_id = $warehouseId;
                $order->user_id = \auth()->id();
                $order->ref_no = $refNo;
                $order->save();

                if ($order->order_type == BulkOutboundOrder::TYPE_CUSTOMER_LABEL) {
                    $order->createCustomerLabelOrderFromData([
                        'items' => $items,
                        'tracking_no' => $tracking_no,
                        'label_image_url' => $label_image_url,
                        'label_image_base64' => $label_image_base64,
                        'package_type' => $package_type,
                        'packing_slip_base64' => null,
                        'reference_1' => $reference_1,
                        'packing_slip_url' => $packing_slip_url
                    ]);
                } elseif ($order->order_type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
                    $order->createBillToThirdOrderFromData([
                        'ship_to' => $ship_to,
                        'ship_from' => $ship_from,
                        'reference_1' => $reference_1,
                        'reference_2' => $reference_2,
                        'shipping_channel_key' => $shipping_channel_key,
                        'packing_slip_url' => $packing_slip_url,
                        'package_type' => $package_type,
                        'items' => $items,
                    ]);
                } else {
                    $order->createOrderFromData($commodities, $boxes, $formData, $isTransport);
                }
            });
        }
        return $this->response();
    }


    /**
     * @throws LogicException
     */
    public function batchStore(Request $request): JsonResponse
    {
        if (!$request->hasFile('file')) {
            throw new LogicException(Helper::trans('outbound-orders.batch-store.file-upload-error'), 422);
        }
        $orderType = $request->post('type');
        $orderReader = match ($orderType) {
            OutboundOrder::TYPE_OUTBOUND_ORDER => new OutboundOrderReader(),# 一件代发
            BulkOutboundOrder::TYPE_CUSTOMER_LABEL => new OutboundOrderCustomerLabelReader(),# 三方（上传）
            BulkOutboundOrder::TYPE_BILL_TO_THIRD => new OutboundOrderBillToThirdReader(),# 三方（直连）
            BulkOutboundOrder::TYPE_TRANSFER => new OutboundOrderTransferReader(),# 批量中转
            default => throw new LogicException(Helper::trans('outbound-orders.batch-store.unknown-order-type'), 422),
        };
        try {
            $response = $orderReader->pushAsyncTask($request->file('file'));
            return $this->response($response);
        } catch (LogicException $e) {
            $message = $e->getMessage();
            throw new LogicException(Helper::trans('outbound-orders.async-excel-reader.error-message', ['message' => $message]));
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Helper::writeLog('async_excel_reader_log', [$message, $traceText]);
            throw new LogicException(Helper::trans('outbound-orders.async-excel-reader.error-message', ['message' => $e->getMessage()]));
        }
    }

    protected function findById($id, $withTashed = false)
    {
        $query = clone $this->baseQuery;

        if ($withTashed) {
            $query = $query->withTrashed();
        }
        return $query->find($id);
    }

    public function destroy($id)
    {
        $order = $this->baseQuery->find($id);
        if (!$order) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
        }

        if ($order->isPlatformOrder()) {
            throw new LogicException(Helper::trans('outbound-orders.duplicate.order-sent-to-temu'));
        }

        $orderToDelete = $order->order_type == OutboundOrder::TYPE_OUTBOUND_ORDER ? $order : BulkOutboundOrder::find($id);
        if ($orderToDelete->canDelete()) {
            $orderToDelete->delete();
        } else {
            throw new LogicException(Helper::trans('outbound-orders.destroy.cannot-delete'));
        }
        return $this->response();
    }


    /**
     * 变更状态
     */
    public function changeState($id, ChangeStateRequest $request)
    {
        /** @var OutboundOrder $order */
        $order = $this->baseQuery->withTrashed()->find($id);
        $message = null;

        if (!$order) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
        }

        $eventName = $request->input('event');


        if ($order->isSmallOrder() && !$order->shipping_channel_key) {
            throw new LogicException(Helper::trans('exceptions.invalid-shipping-channel', ['key' => '']));
        }

        try {
            if ($eventName == 'confirm') {
                // 小包为异步确认
                if ($order->isSmallOrder()) {
                    $serviceClass = BTaskOutboundOrdersConfirm::class;
                    $this->subSpreadBatchConfirm($request, $serviceClass, [$id]);
                    return $this->response();
                } else {
                    $order = BulkOutboundOrder::find($id);
                    $order->confirm();
                    $message = Helper::trans('outbound-orders.change-state.confirm-success');
                }
            }

            // 退回草稿
            if ($eventName == 'cancel_confirm') {
                if ($order->isPlatformOrder()) {
                    throw new LogicException(Helper::trans('outbound-orders.change-state.order-sent-to-platform'));
                }
                if ($order->isSmallOrder()) { //小包出库
                    // 去掉渠道显性判断 USPS_FC_PACKAGE 1. 是否可以退回草稿 否
                    // 去掉渠道显性判断 USPS_PM 3. 是否可以退回草稿 否
                    // 去掉渠道显性判断 USPS_PM_FR_LB 2. 是否可以退回草稿 否
                    /** @var ShippingChannel $shippingChannel */
                    $shippingChannel = $order->getShippingChannel();
                    if ($shippingChannel && !$shippingChannel->canCancelConfirm()) { /** @phpstan-ignore-line */
                        throw new LogicException(Helper::trans('outbound-orders.change-state.shipping-channel-cannot-revert', ['channel' => $shippingChannel->getAttribute('key')]));
                    }
                    if ($order->isPlatformOrder()) {
                        throw new LogicException(Helper::trans('outbound-orders.change-state.order-sent-to-temu'));
                    }
                    $order->runEvent('cancel_confirm');
                } else { // 大宗出库
                    $order = BulkOutboundOrder::findOrFail($id);
                    if ($order->isPlatformOrder()) {
                        throw new LogicException(Helper::trans('outbound-orders.duplicate.order-sent-to-temu'));
                    }
                    $order->runEvent('cancel_confirm');
                }
                    $message = Helper::trans('outbound-orders.change-state.revert-success');
            }

            // 以下都适用于大宗订单，所以用大宗模型 BulkOutboundOrder
            $order = BulkOutboundOrder::find($id);
            if ($eventName == 'confirm-sub-box') {
                $order->runEvent('confirm_sub_box');
                $message = '确认成功';
            }

            if ($eventName == 'confirm-packing-slip') {
                $order->checkPackingSlip();
                $order->runEvent('confirm_packing_slip');

                return $this->response(['redirect' => url('home.outbound-orders.index')]);
            }

            if ($eventName == 'revert-sub-box') {
                $order->runEvent('revert_sub_box');
                    $message = Helper::trans('outbound-orders.change-state.request-rebox');
            }

            // 自提增加client 端确认 tracking
            if ($eventName == 'confirm-tracking') {
                $bool = false;
                if ($order->isCustomChannel()) {
                    $bool = $order->boxes->every(function ($value, $key) {
                        return $value->tracking_no;
                    });
                }

                if ($bool) {
                    $order->runEvent('confirm_tracking');
                    $message = Helper::trans('outbound-orders.change-state.tracking-confirmed');
                } else {
                    throw new LogicException(Helper::trans('outbound-orders.change-state.confirm-all-box-tracking'));
                }
            }
        } catch (UserStatementException | LogicException | Exception $e) {
            return $this->response([], $e->getMessage(), 400);
        }

        return $this->response([], $message);
    }


    public function remarkSave(RemarkSaveRequest $request, $id)
    {
        $order = BulkOutboundOrder::find($id);
        if (!$order) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found', ['id' => $id]));
        }
        $remark = $request->input('remark');

        $order->remark = $remark;
        $order->save();

        return $this->response();
    }

    public function lackLabelOrders(LackLabelOrdersRequest $request)
    {
        $onlyCount = 1 == $request->input('onlyCount') ? true : false;
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $user = Auth::user();
        $orderTypes = [BulkOutboundOrder::TYPE_CUSTOMER_LABEL];

        $query = BulkOutboundOrder::query()
            ->where('user_id', $user->id)
            ->where('warehouse_id', $warehouseId)
            ->whereIn('order_type', $orderTypes)
            ->whereNull('label_image_url');
        $query->setEagerLoads([]);
        if ($onlyCount) {
            return $this->response(['total' => $query->count()]);
        }

        /** @var Collection<OutboundOrder> $orders */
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
            $order->trackings = $order->tracking_no;
        }
        return $this->response($orders);
    }

    /**
     * 分页返回箱子数据
     * @param $id
     * @param Request $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function getBoxPageData($id, Request $request)
    {
        $order = BulkOutboundOrder::withTrashed()->find($id);
        if (!$order) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
        }
        if ($order->isNotTransfer()) {
            throw new LogicException(Helper::trans('outbound-orders.get-box-page-data.invalid-order-type', ['type' => $order->order_type]));
        }
        $boxIds = $order->boxes->pluck('id')->toArray();
        /** @var mixed $boxes */
        $boxes = OutboundOrderDeliveryBox::query()
            ->whereIn('id', $boxIds)
            ->with([
                'items.commodity',
            ])
            ->orderBy('id')
            ->paginate($request->input('perPage', 50));

        $boxesCollect = $boxes->getCollection();
        $boxesCollect->each(function ($box) use ($order) {
            $box->label_image_url = $order->order_type == BulkOutboundOrder::TYPE_CUSTOMER_LABEL ? $box->label_image_url : null;
        });
        $boxes->setCollection($boxesCollect);
        return $this->response($boxes);
    }


    /**
     * @throws LogicException
     */
    public function exportSubBoxes($id): JsonResponse
    {
        $order = OutboundOrder::find($id);
        if (isset($order) && $order->isNotTransfer()) {
            $data = [];
            foreach ($order->items as $item) {
                $row['boxId'] = 'N/A';
                $row['weight'] = $item->commodity->weight;
                $row['tracking'] = $order->tracking_no;
                $row['length'] = $item->commodity->length;
                $row['width'] = $item->commodity->width;
                $row['height'] = $item->commodity->height;
                $row['barCode'] = $item->commodity->barCode;
                $row['SKU'] = $item->commodity->SKU;
                $row['count'] = $item->count;
                $data[] = $row;
            }
        } else {
            $order = BulkOutboundOrder::find($id);
            $data = [];
            if (!$order) {
                throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
            }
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
        }
        $startTime = date('Y-m-d H:i:s', time());
        //创建任务
        $dataRedis['exportName'] = OutboundOrderBoxExcelWriter::getExcelName($order->orderId);
        $dataRedis['list'] = (new OutboundOrderBoxWriter(
            $data,
            OutboundOrderBoxExcelWriter::getExcelName($order->orderId)
        ))->toDataArray();
        try {
            /** @var AdminUser|null $user */
            $user = \Auth::user();
            $makeData = OutboundOrderBoxExcelWriter::makeNew(
                [SnowflakeService::getInstance()->snowflake->id()],
                $user,
                [
                    'taskHash' => [
                        'orderId' => $order->orderId,
                        'id' => $id,
                    ],
                    'concurrency' => OutboundOrderBoxExcelWriter::$concurrency,
                ],
                $startTime
            );
            $dataRedis['id'] = $makeData->getModelId();
            // 抛入异步服务处理excel导出
            $res = (new AsyncTaskService())
                ->redisLPush(OutboundOrderBoxExcelWriter::TYPE, $dataRedis);
            return $this->response([
                'res' => $res,
                'taskName' => $dataRedis['exportName'],
                'id' => $makeData->getModelId()]);
        } catch (LogicException | Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Feishu::sendNotifyText(
                OutboundOrderBoxExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                Feishu::LEVEL_WARN
            );
            Helper::writeLog('async_excel_writer_log', $message);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        }
    }


    public function getPackingSlip($id)
    {
        $order = OutboundOrder::find($id);
        $res_filepath = storage_path('/labels/');

        $res_filepath = $res_filepath . \auth()->id() . "_" . $order->third_part_order_id . ".zip";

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
     * 批量上传箱唛
     * @return JsonResponse|mixed
     * @throws \App\Exceptions\LogicException
     */
    public function batchPickingSlips(BatchPickingSlipsRequest $request)
    {
        $slips = $request->json('slips');
        if (empty($slips) || !is_array($slips)) {
            throw new LogicException(Helper::trans('outbound-orders.batch-picking-slips.upload-error'));
        }
        $user = Auth::user();

        $max = 50;
        if (count($slips) > $max) {
            throw new LogicException(Helper::trans('outbound-orders.batch-picking-slips.max-files-exceeded', ['max' => $max]));
        }

        $fails = [];
        $succeeds = [];


        // 以orderId为文件名
        foreach ($slips as $v) {
            if (!is_array($v) || !isset($v['orderId'])) {
                Helper::writeLog('debug', 'batchPickingSlips ERROR: json item wrong |' . json_encode($slips));
                continue;
            }
            $orderId = $v['orderId'];


            try {
                $matchedOrder = OutboundOrder::query()
                    ->where('orderId', $orderId)
                    ->where('user_id', $user->id)
                    ->whereIn('order_type', [BulkOutboundOrder::TYPE_CUSTOMER_LABEL, BulkOutboundOrder::TYPE_BILL_TO_THIRD])
                    ->first();

                if (!$matchedOrder) {
                    $fails[] = [
                        'orderId' => $orderId,
                        'error' => Helper::trans('outbound-orders.batch-picking-slips.order-not-found'),
                    ];
                    continue;
                }

                if ($matchedOrder->state !== OutboundOrder::STATE_DRAFT) {
                    $fails[] = [
                        'orderId' => $orderId,
                        'error' => Helper::trans('outbound-orders.batch-picking-slips.draft-state-required'),
                    ];
                    continue;
                }

                if (!isset($v['packing_slip_url']) || empty($v['packing_slip_url'])) {
                    $fails[] = [
                        'orderId' => $orderId,
                        'error' => Helper::trans('outbound-orders.batch-picking-slips.file-upload-failed'),
                    ];
                    continue;
                }

                if (!starts_with($v['packing_slip_url'], 'packing-slips')) {
                    $fails[] = [
                        'orderId' => $orderId,
                        'error' => Helper::trans('outbound-orders.batch-picking-slips.invalid-file-url'),
                    ];
                    continue;
                }

                // 成功匹配，保存
                $matchedOrder->packing_slip_url = $v['packing_slip_url'];
                $matchedOrder->save();
                $succeeds[] = [
                    'orderId' => $orderId,
                    'id' => $matchedOrder->id,
                ];
            } catch (\Exception $e) {
                $fails[] = [
                    'orderId' => $orderId,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $this->response(['succeeds' => $succeeds, 'fails' => $fails]);
    }

    /**
     * 获取商品可用库存
     * @param CommodityAvailableStockRequest $request
     * @return JsonResponse
     */
    public function commodityAvailableStock(CommodityAvailableStockRequest $request)
    {
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        /** @psalm-suppress UndefinedMagicMethod */
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $query = Commodity::query();
        $query = $query->withoutDisabled();
        $queryMultiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
        $query->bySKU($queryMultiSkuOrBarCode);
        $resources = $query->get();
        $commodityIds = $resources->pluck('id')->toArray();
        $countGroupByType = WarehouseStorage::getCountGroupByType($commodityIds, $warehouseId);
        foreach ($resources as $info) {
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->in_stock_count_detail = $countGroupByType[$info->id];
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->in_stock_count = $countGroupByType[$info->id]['total'];
        }
        return $this->response([
            'commodity' => $resources,
        ]);
    }
}
