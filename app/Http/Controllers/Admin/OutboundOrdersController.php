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
use App\Http\Requests\Admin\OutboundOrdersController\ChangeShippingChannelRequest;
use App\Http\Requests\Admin\OutboundOrdersController\EditRequest;
use App\Http\Requests\Admin\OutboundOrdersController\IndexRequest;
use App\Http\Requests\Admin\OutboundOrdersController\SearchRequest;
use App\Http\Requests\Admin\OutboundOrdersController\ShowRequest;
use App\Jobs\Kafka\AdminBulkOutboundOrderGetLabels;
use App\Jobs\Kafka\AdminBulkOutboundOrderPrintLabels;
use App\Jobs\Temu\BulkOrderDeleteStatus;
use App\Jobs\Temu\OrderDeleteStatus;
use App\MessageHelper;
use App\Models\RobotOrderJob;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\PackingMaterial;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\Manager\Host\Outbound\OutboundOrdersExcelWriter;
use App\Services\AsyncTask\ExcelWriter\Service\Outbound\OutboundOrderWriter;
use App\Services\BackendTask\BTaskAdminBulkOutboundOrderGetLabels;
use App\Services\BackendTask\BTaskAdminBulkOutboundOrderPrintLabels;
use App\Services\BackendTask\BTaskAdminOutboundOrdersDelete;
use App\Services\DataType\Scopes\OutboundOrderTypeScope;
use App\Services\Lock\SimpleRoughLock;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Services\WeChatService;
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

class OutboundOrdersController extends BaseController
{
    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    public function search(SearchRequest $request)
    {
        // 扫描进来的原始orderID或Tracking
        $query1 = $request->input('query1');
        // 使用tracking规范自动调整的Tracking
        $query2 = $request->input('query2');
        $query3 = $request->input('query3');

        if (strlen($query1) < 1 || strlen($query2) < 1) {
            return $this->response([], 'tracking不能为空', 422);
        }
        //$query1长度大于34的时候$query3必填
        if (strlen($query1) >= 34 && strlen($query3) < 1) {
            return $this->response([], 'query3不能为空', 422);
        }

        $order = OutboundOrder::decideTrashed()
            ->with('items.commodity')
            ->where('orderId', $query1)
            ->orWhere('tracking_no', $query1)
            ->orWhere('orderId', $query2)
            ->orWhere('tracking_no', $query2);

        if (strlen($query1) >= 34 && strlen($query3) >= 1) {
            $order->orWhere('orderId', $query3)
                ->orWhere('tracking_no', $query3);
        }
        $order = $order->first();

        // 查不到小包订单，查大宗订单
        $deliveryBoxes = OutboundOrderDeliveryBox::query()
            ->where('created_at', '>', now()->startOfDay()->addMonths(-6))
            ->where(function ($query) use ($query1, $query2, $query3) {
                $query->orWhere('tracking_no', $query1)
                    ->orWhere('tracking_no', $query2);
                if (strlen($query1) >= 34 && strlen($query3) >= 1) {
                    $query->orWhere('tracking_no', $query3);
                }
            })
            ->orWhereHas('delivery.order', function ($query) use ($query1, $query2, $query3) {
                $query->where('orderId', $query1)
                    ->orWhere('tracking_no', $query1)
                    ->orWhere('orderId', $query2)
                    ->orWhere('tracking_no', $query2);
                if (strlen($query1) >= 34 && strlen($query3) >= 1) {
                    $query->orWhere('orderId', $query3)
                        ->orWhere('tracking_no', $query3);
                }
            })
            ->get();

        if (!$order && !$deliveryBoxes) { /** @phpstan-ignore-line */
            return $this->response([], '未找到订单记录', 422);
        }

        // 小包订单
        $newItems = [];
        if ($order && $order->isSmallOrder()) {
            if (is_null($request->input('skip-state-check')) && !$order->isState(OutboundOrder::STATE_SORTED)) {
                $humanState = $order->humanState();
                return $this->response([], '订单状态不正确，该订单状态为：' . $humanState . $order->state . $order->orderId, 422);
            }

            // 去掉渠道显性判断 PAC_SS 7. 是否允许执行扣费
            // PAC_SS 渠道,未填写价格不允许执行扣费
            /** @var ShippingChannel $shippingChannel */
            $shippingChannel = $order->getShippingChannel();
            if ($shippingChannel && !$shippingChannel->canExecCharge($order)) { /** @phpstan-ignore-line */
                throw new LogicException("订单：{$order->orderId} 为 {$order->shipping_channel_key} 渠道，未添加费用，不能扫描出库。");
            }

            if ($request->input('source-from') == 'return-order-claim' && !$order->user->can_claim) {
                return $this->response([], __("exceptions.unactivated-return-order-service"), 422);
            }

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
        } elseif (($order && $order->isBulkOrder()) || $deliveryBoxes) { /** @phpstan-ignore-line */
            /** @var BulkOutboundOrder $order */
            $order = $order; // 避免静态检查报错

            // 大宗订单
            $orderLists = [];
            foreach ($deliveryBoxes as $_dBox) {
                $_orderId = BulkOutboundOrder::deliveryOrderMap($_dBox->delivery_id);
                if (!isset($orderLists[$_orderId])) {
                    $_orderQuery = BulkOutboundOrder::query()->where('id', $_orderId);
                    $_orderQuery->setEagerLoads([]);
                    $_order = $_orderQuery->first();
                    if ($_order && in_array($_order->order_type, BulkOutboundOrder::typesForScan())) {
                        $orderLists[$_orderId] = $_order;
                    }
                }
            }
            if (count($orderLists) > 1) {
                $msg = '根据tracking查找到了多条订单：';
                foreach ($orderLists as $_order) {
                    $msg .= $_order->orderId . ', ';
                }
                $msg = rtrim($msg, ', ');
                return $this->response([], $msg, 422);
            }
            if (count($orderLists) < 1) {
                return $this->response([], '未找到可扫描类型的订单记录', 422);
            }
            $order = current($orderLists);

            if (!in_array($order->order_type, BulkOutboundOrder::typesForScan())) {
                return $this->response([], '订单类型不正确，该订单类型为：' . $order->order_type, 422);
            }
            if (!$order->isState(BulkOutboundOrder::STATE_SORTED)) {
                $humanState = $order->state;
                return $this->response([], '订单状态不正确，该订单状态为：' . $humanState, 422);
            }

            //$order = BulkOutboundOrder::find($order->id); //读取一堆附加数据
            $data = $order->toArray();

            $boxes = $order->boxes;
            if ($order->scanTypeButIgnore($boxes)) { //历史订单：如果一个订单有多个box，其中有tracking不相同的box。
                return $this->response([], '订单：' . $order->orderId . ' 里的箱子包含有两种以上的tracking，请到大宗订单列表中操作发货。', 422);
            }
            foreach ($boxes as $_box) {
                foreach ($_box->items as $item) {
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
            }
            // 大宗的包材，是在箱子里面的。 而小包的包材是在订单里面的。
            $data['package_type'] = $boxes->first()->package_type;
            $data['label_image_url'] = $boxes->first()->label_image_url;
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
        $order = OutboundOrder::query()
            ->withTrashed()
            ->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->find($id);

        if (!$order) {
            throw new LogicException("Order not found.");
        }

        if (in_array($order->order_type, BulkOutboundOrder::supportOrderTypes())) {
            $order = BulkOutboundOrder::query()
                ->withTrashed()
                ->find($id);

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
            $order = json_decode($order, true);
            // 去除delivery 里面的boxes 的数据量，boxes相关的所有数据通过另外接口分页返回给前端
            foreach ($order['deliveries'] as $key => $delivery) {
                unset($order['deliveries'][$key]['boxes']);
                $order['deliveries'][$key]['boxes'] = [];
            }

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
            ->orderBy('deleted_at', 'desc')
            ->orderBy('created_at', 'desc');
        $ordersQuery->when($isTransport !== null, function ($query) use ($isTransport) {
            return $query->where('is_transport', $isTransport ? true : false);
        });

        // 如果传递了 customChannel ，则找到关联的 bulk_outbound_order_deliveries 记录，只筛选这些记录的订单
        $ordersQuery->when($customChannel !== null, function ($query) use ($customChannel) {
            return $customChannel == 0 ? $query->whereDoesntHave('deliveries', function ($q) {
                $q->where('custom_channel', 1);
            }) : $query->whereHas('deliveries', function ($q) {
                $q->where('custom_channel', 1);
            });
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
            $useIdIn = true;
            if ($commodities->isNotEmpty()) {
                $idIn = array_merge(OutboundOrder::withTrashed()->whereIn('user_id', $commodities->pluck('user_id'))
                    ->where('warehouse_id', $warehouseId)
                    ->whereHas('items', function ($query) use ($commodities) {
                        $query->whereIn('commodity_id', $commodities->pluck('id'));
                    })->pluck('id')->toArray(), $idIn);
                $idIn = array_merge(OutboundOrder::withTrashed()->whereIn('user_id', $commodities->pluck('user_id'))
                    ->where('warehouse_id', $warehouseId)
                    ->whereHas('deliveryItems', function ($query) use ($commodities) {
                        $query->whereIn('commodity_id', $commodities->pluck('id'));
                    })->pluck('id')->toArray(), $idIn);
            }
        }

        if ($queryMultiOrderId) {
            $queryOrderIds = explode(',', $queryMultiOrderId);

            // 先提前找出订单，避免复杂的查询；
            $idIn = array_merge(OutboundOrder::withTrashed()->whereIn('orderId', $queryOrderIds)
                ->orWhereIn('tracking_no', $queryOrderIds)
                ->orWhereIn('erp_order_id', $queryOrderIds)
                ->pluck('id')->toArray(), $idIn);

            $toArray = OutboundOrderDeliveryBox::whereIn('tracking_no', $queryOrderIds)
                ->pluck('delivery_id')
                ->pipe(function ($deliveryIds) {
                    return OutboundOrderDelivery::whereIn('id', $deliveryIds)->pluck('order_id');
                })->toArray();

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
                $ordersQuery->where('state', $queryState);
            }
        } else {
            $ordersQuery->withTrashed();
        }

        if ($queryChannel) {
            $ordersQuery->where(function ($_query) use ($queryChannel) {
                $_query->where('shipping_channel_key', $queryChannel)
                    ->orWhereHas('deliveries', function ($__query) use ($queryChannel) {
                        $__query->where('shipping_channel_key', $queryChannel);
                    });
            });
        }

        if ($queryIsMultiOrder != null) {
            $ordersQuery->where('item_count', $queryIsMultiOrder == 'true' ? '>' : '=', 1);
        }

        if ($queryRefNo) {
            $queryRefNos = explode(",", $queryRefNo);
            $idIn = array_merge(OutboundOrder::withTrashed()->whereIn('ref_no', $queryRefNos)->pluck('id')->toArray(), $idIn);
            $idIn = array_merge(OutboundOrder::withTrashed()->whereHas('deliveries', function ($query) use ($queryRefNos) {
                $query->whereIn('reference_1', $queryRefNos)
                    ->orWhereIn('reference_2', $queryRefNos);
            })->pluck('id')->toArray(), $idIn);

            $useIdIn = true;
            $removeTime = true;
        }

        if ($queryTrackingStatus) {
            $ordersQuery->where('state', 'finished')
                ->where('delivery_info', $queryTrackingStatus);
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            // 导出时限制查询范围不能超过三个月
            if ($exportExcel && $from->copy()->endOfDay()->floatDiffInMonths($to) > 3 && !$removeTime) {
                throw new LogicException('导出时间范围不能超过三个月');
            }
            $ordersQuery->whereBetween('created_at', [$from, $to]);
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

        if (!$exportExcel || ($exportExcel && !$ids)) {
            $isQueryWarehouse = true;
        }

        list($ordersQuery, $qParams, $removeTime) = $this->dealCommonQueries($request, $isQueryWarehouse);

        // label 是否已打印筛选
        if ($isPrinted !== null) {
            if ($isPrinted === 'true') {
                $ordersQuery->whereNotNull('last_printed_at');
            } elseif ($isPrinted === 'false') {
                $ordersQuery->whereNull('last_printed_at');
            }
        }

        $ordersQuery->with(['items.commodity', 'shipTo']);

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            if ($ids) {
                $ordersQuery->whereIn('id', explode(',', $ids));
            }
            //默认三个月
            if (!$removeTime) {
                $to = now()->endOfDay();
                $from = $to->copy()->addMonths(-3)->startOfDay();
                $ordersQuery->whereBetween('created_at', [$from, $to]);
            }
            //创建任务
            $user = Auth::guard('admin')->user();
            $list = $ordersQuery->with(['warehouse','items','items.commodity'])->get();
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
                throw new LogicException($e->getMessage());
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
            if ($order->isBulkOrder()) {
                $order->shipping_channel_key = $order->deliveries->isNotEmpty() ? $order->deliveries->first()->shipping_channel_key : '';
                $order->ship_to = $order->deliveries->isNotEmpty() ? $order->deliveries->first()->ship_to : '';
            }
//            unset($order->deliveries);
        }
        $pagination->setCollection($orders);
        return $this->response($pagination);
    }


    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        //如果没有选定任何一种可作废的状态，直接返回0。（前端也应该判断是否出现按钮）
        $currentState = $request->input('queryState');
        if (!$currentState || !in_array($currentState, OutboundOrder::adminCanDeleteStates())) {
            throw new LogicException('请先选择合适的状态。');
        } else {
            return $this->spreadBatchCommonDeal($request, BTaskAdminOutboundOrdersDelete::class);
        }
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
                throw new LogicException('当前可执行的该类订单数目为' . $totalTargetNum . '，数目过大，请缩小筛选范围。');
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
                return $this->response([], '未查找到相应订单, 请核对订单号', 404);
            }

            if ($order->isBulkOrder()) {
                return $this->response([], '该类型的订单不支持变更渠道：' . $order->order_type, 400);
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
     * @param \Illuminate\Http\Request $request
     * @return JsonResponse|mixed
     */
    public function changeOrderShippingChannel($id, Request $request)
    {
        $order = OutboundOrder::find($id);
        $newChannelKey = $request->input('newChannelKey');

        if ($order->isBulkOrder()) {
            return $this->response([], '该类型的订单不支持变更渠道：' . $order->order_type, 400);
        }

        if (!$order) {
            return $this->response([], '未查找到订单', 404);
        }
        // TEMU订单不能修改渠道
        if ($order->isTemuOrder()) {
            return $this->response([], '此订单已经提交给TEMU，无法修改订单信息', 404);
        }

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

    public function destroy($id)
    {
        /** @var Outboundorder|BulkOutboundOrder $order */
        $order = $this->getOneOrder($id);

        // 大宗订单
        if (BulkOutboundOrder::class == get_class($order)) {
            if (!$order->canAdminDelete()) {
                throw new LogicException('该订单目前状态已无法删除，请联系至美通。');
            }
        } else {
            // 小包订单
            if (!$order->adminCanDelete()) {
                throw new LogicException('该订单目前状态已无法删除，请联系至美通。');
            }
        }

        DB::transaction(function () use ($order) {
            if ($order->isTemuOrder()) {
                if (BulkOutboundOrder::class == get_class($order)) {
                    BulkOrderDeleteStatus::dispatch($order, $order->state, $order->state)->onQueue('temu:bulk-order-admin-delete-status')->afterCommit();
                } else {
                    OrderDeleteStatus::dispatch($order, $order->state, $order->state)->onQueue('temu:order-admin-delete-status')->afterCommit();
                }
            } else {
                $order->delete();
            }
            // 有对应的作业，则把作业更新为已作废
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
    public function finishSort($id)
    {
        /** @var Outboundorder|BulkOutboundOrder $order */
        $order = $this->getOneOrder($id);

        if (!$order) {
            throw new LogicException('订单已作废，不能完成分拣');
        }

        if ($order->hasSorted()) {
            throw new LogicException('该订单已完成分拣，请勿重复操作');
        }

        DB::transaction(function () use ($order) {
            $order->runEvent('finish_sort');

            // 有对应的作业，则把作业更新为已分拣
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

    public function getLabel($id, Request $request)
    {
        $order = $this->getOneOrder($id);

        // 非大宗出库单
        if (BulkOutboundOrder::class != get_class($order)) {
            throw new LogicException("订单类型：{$order->order_type} 不支持该操作");
        }
        $order->getLabel();
        $order->auto_label = 1;
        $order->save();

        return $this->response();
    }

    public function subBox($id)
    {
        $order = $this->getOneOrder($id);

        // 非大宗出库单
        if (BulkOutboundOrder::class != get_class($order)) {
            throw new LogicException("订单类型：{$order->order_type} 不支持分箱");
        }

        foreach ($order->deliveries as $index => $delivery) {
            try {
                $delivery->subBoxFulfilled();
            } catch (LogicException $exception) {
                $message = '发货信息' . ($index + 1) . '中的' . $exception->getMessage() . '请修改分箱信息';
                return $this->response([], $message, 400);
            }
        }

        $order->runEvent('sub_box');

        return $this->response(['redirect' => url('admin.outbound-orders.index')], '分箱成功');
    }

    public function changeState($id, Request $request)
    {
        $order = $this->getOneOrder($id);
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
                    in_array($order->order_type, BulkOutboundOrder::typesForScan())
                    && $order->state === BulkOutboundOrder::STATE_SORTED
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
                        $commodity = Commodity::find($item->commodity_id);
                        $product .= $commodity->declareChineseName . ",";
                        $count .= $item->count . ",";
                        $storage .= $commodity->warehouseMountedCount($order->warehouse_id) . ",";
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


    private function getLabelsByKafka($id)
    {
        Helper::writeLog('kafka_bulk_get_labels', $id . ' | task start');

        $order = $this->getOneOrder($id);

        // 非大宗出库单
        if (BulkOutboundOrder::class != get_class($order)) {
            throw new LogicException("订单类型：{$order->order_type} 不支持该操作");
        }

        if (!$order) { /** @phpstan-ignore-line */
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
        $html = view('admin.bulk.outbound-orders.get-labels', ['task' => null]);
        return response($html);
    }

    public function getLabels($id)
    {
        return $this->getLabelsByKafka($id);
    }


    public function checkInventories(Request $request)
    {
        $ids = $request->input('ids');
        $ids = explode(',', $ids);

        $availableOrderIds = [];
        $tempStoragesCount = [];

        $orders = BulkOutboundOrder::setEagerLoads([])
            ->select(DB::raw("id, type, order_type, created_at, warehouse_id,
            (select string_agg(commodity_id || ':' || count, ',') from outbound_order_delivery_items
            left join outbound_order_deliveries on outbound_order_deliveries.id = outbound_order_delivery_items.delivery_id
            where outbound_order_deliveries.order_id = outbound_orders.id
            and outbound_orders.is_mws = false
            and outbound_orders.deleted_at IS NULL) as commodity_id_with_counts"))
            ->whereIn('id', $ids)
            ->whereIn('order_type', BulkOutboundOrder::batchPrintStates())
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
            throw new LogicException("Order not found.");
        }

        if (in_array($order->order_type, BulkOutboundOrder::supportOrderTypes())) {
            $order = BulkOutboundOrder::query()->find($id);
        } else {
            $order = OutboundOrder::query()->find($id);
        }

        return $order;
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
            ->whereIn('order_type', BulkOutboundOrder::batchPrintStates())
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
     * 批量打印大宗订单label；合并多个PDF为一个PDF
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
        $boxes = OutboundOrderDeliveryBox::query()
            ->whereIn('delivery_id', $boxIds)
            ->with([
                'items.commodity',
            ])
            ->orderBy('id')
            ->paginate($request->input('perPage', 50));

        return $this->response($boxes);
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

        if (!$order) {
            throw new LogicException("Order not found.");
        }

        $order->meta = array_merge($order->meta ?? [], ['tray_count' => $tray_count]);
        $order->save();

        return $this->response();
    }
}
