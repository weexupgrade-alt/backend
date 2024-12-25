<?php

namespace App\Http\Controllers\Api\V3\Services;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\ApiV3Exception;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\PackingMaterial;
use App\Services\DataType\Scopes\OutboundOrderTypeScope;
use App\ShippingChannel;
use App\ShippingOrder;
use App\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OutboundOrdersService
{
    protected $baseQuery;
    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $request // 请求体参数
     * @throws Exception
     * 查询出库单列表
     */
    protected function dealCommonQueries(Request $request, $createdAtOrder = 'desc'): array
    {
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $queryMultiOrderId = $request->input('multiOrderIds');
        $multiErpOrderIds = $request->input('multiErpOrderIds');
        $multiBarCodeOrSKU = $request->input('multiBarCodeOrSKU');
        $queryContactName = $request->input('contactName');
        $queryRefNo = $request->input('refNo');
        $orderType = $request->input('orderType');
        $queryChannel = $request->input('shippingChannelKey');
        $queryDateRange = $request->input('createdAtDateRange');
        $currentState = $request->input('currentState');
        $queryTrackingStatus = $request->input('trackingStatus');
        $queryIsMultiOrder = $request->input('isMultiOrder') == 'true' || $request->input('isMultiOrder') == '1';
        $isOutOfStock = $request->input('isOutOfStock') == 'true' || $request->input('isOutOfStock') == '1';
        $isTransport = $request->input('isTransport') == 'true' || $request->input('isTransport') == '1';
        $isCustomChannel = $request->input('isCustomChannel') == 'true' || $request->input('isCustomChannel') == '1';
        // 精准查询移除时间限制
        $removeTime = false;
        $idIn = [0]; //放一个1占位
        $useIdIn = false;
        $this->baseQuery = OutboundOrder::query()
            ->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->where('user_id', Auth::user()->id);
        $ordersQuery = $this->baseQuery
            ->with(['items', 'shipTo'])
            ->orderBy('created_at', $createdAtOrder)
            ->orderBy('id', 'desc');

        $ordersQuery->when($isTransport, function ($query) use ($isTransport) {
            return $query->where('is_transport', $isTransport);
        });

        // 如果传递了 customChannel ，则找到关联的 bulk_outbound_order_deliveries 记录，只筛选这些记录的订单
        $ordersQuery->when($isCustomChannel, function ($query) use ($isCustomChannel) {
            if ($isCustomChannel) {
                return $query->whereHas('deliveries', function ($q) {
                    $q->where('custom_channel', 1);
                });
            } else {
                return $query->whereDoesntHave('deliveries', function ($q) {
                    $q->where('custom_channel', 1);
                });
            }
        });

        if ($orderType) {
            $ordersQuery->where('order_type', $orderType);
        }

        $ordersQuery->where('warehouse_id', $warehouseId);

        if ($multiBarCodeOrSKU) {
            $querySkus = explode(',', $multiBarCodeOrSKU);
            $commodities = Commodity::query()->select(['id', 'user_id'])
                ->whereIn('SKU', $querySkus)
                ->orWhereIn('barCode', $querySkus)
                ->get();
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

        if ($queryChannel) {
            $ordersQuery->where(function ($_query) use ($queryChannel) {
                $_query->where('shipping_channel_key', $queryChannel)
                    ->orWhereHas('deliveries', function ($__query) use ($queryChannel) {
                        $__query->where('shipping_channel_key', $queryChannel);
                    });
            });
        }

        // 订单的 items 中，只要 count 数量相加大于 1，就表示该订单是多订单
        if ($queryIsMultiOrder) {
            $ordersQuery->where('item_count', '>', 1);
        } elseif ($request->has('isMultiOrder')) {
            $ordersQuery->where('item_count', 1);
        }

        if ($queryTrackingStatus) {
            $ordersQuery->where('state', 'finished')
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
            $idIn = array_merge(OutboundOrder::withTrashed()->where('user_id', Auth::user()->id)
                ->whereIn('orderId', $queryOrderIds)
                ->orWhereIn('tracking_no', $queryOrderIds)
                ->pluck('id')->toArray(), $idIn);
            $idIn = array_merge(OutboundOrderDeliveryBox::query()->whereIn('tracking_no', $queryOrderIds)
                ->pluck('delivery_id')
                ->pipe(function ($deliveryIds) {
                    return OutboundOrderDelivery::query()->whereIn('id', $deliveryIds)->pluck('order_id');
                })->toArray(), $idIn);
            $useIdIn = true;
            $removeTime = true;
        }
        if ($multiErpOrderIds) {
            $multiErpOrderIds = explode(',', $multiErpOrderIds);
            $idIn = array_merge(OutboundOrder::withTrashed()->where('user_id', Auth::user()->id)
                ->orWhereIn('erp_order_id', $multiErpOrderIds)
                ->pluck('id')->toArray(), $idIn);
            $useIdIn = true;
            $removeTime = true;
        }
        if ($queryRefNo) {
            $queryRefNos = explode(",", $queryRefNo);
            $idIn = array_merge(OutboundOrder::withTrashed()
                ->where('user_id', Auth::user()->id)
                ->whereIn('ref_no', $queryRefNos)->pluck('id')->toArray(), $idIn);
            $idIn = array_merge(OutboundOrder::withTrashed()
                ->where('user_id', Auth::user()->id)
                ->whereHas('deliveries', function ($query) use ($queryRefNos) {
                    $query->whereIn('reference_1', $queryRefNos)
                    ->orWhereIn('reference_2', $queryRefNos);
                })->pluck('id')->toArray(), $idIn);

            $useIdIn = true;

            $removeTime = true;
        }
        if ($queryContactName) {
            $useIdIn = true;

            $idIn = array_merge(OutboundOrder::withTrashed()
                ->where('user_id', Auth::user()->id)
                ->whereHas('shipTo', function ($query) use ($queryContactName) {
                    $query->where('contact_name', $queryContactName);
                })->pluck('id')->toArray(), $idIn);

            $idIn = array_merge(OutboundOrderDelivery::whereHas('shipTo', function ($query) use ($queryContactName) {
                $query->where('contact_name', $queryContactName);
            })->pluck('order_id')->toArray(), $idIn);
            $removeTime = true;
        }

        if (!$removeTime) {
            if ($queryDateRange) {
                [$startDate, $endDate] = explode(' - ', $queryDateRange);
                $from = Carbon::parse($startDate)->startOfDay();
                $to = Carbon::parse($endDate)->endOfDay();
                if ($from->copy()->endOfDay()->diffInMonths($to) > 3) {
                    throw new ApiV3Exception('查询时间范围不能超过三个月');
                }
            }
            $ordersQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($currentState == 'confirmed') {
            $ordersQuery->confirmed();
        } else {
            if ($currentState == 'deleted') {
                $ordersQuery->withTrashed()->whereNotNull('deleted_at');
            } else {
                if ($currentState) {
                    $ordersQuery->where('state', $currentState);
                } else {
                    $ordersQuery->withTrashed();
                }
            }
        }

        if ($isOutOfStock === true) {
            $ordersQuery->where('stock_sufficiency', false);
        } elseif ($request->has('isOutOfStock') && $isOutOfStock === false) {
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
     * @throws LogicException|Exception
     * 出库单列表
     */
    public function index($request)
    {
        list($ordersQuery) = $this->dealCommonQueries($request);
        $ordersQuery->with(['items.commodity', 'shipTo', 'deliveryItems.commodity']);

        $pagination = $this->baseQuery->paginate($request->input('limit', 50));
        $orders = $pagination->getCollection();
        foreach ($orders as $order) {
            $trackingArr = $order->makeCachedTrackings(true);
            // 转化为前端使用的格式
            $order->trackings = $order->trackings(true, 2, $trackingArr);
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
                $order->shipping_channel_key = $order->deliveries->isNotEmpty()
                    ?
                    $order->deliveries->first()->shipping_channel_key : '';
                $order->ship_to = $order->deliveries->isNotEmpty() ? $order->deliveries->first()->ship_to : '';
            }
        }
        $pagination->setCollection($orders);
        return $pagination;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param string|null $orderId //通过id查询订单
     * @param string|null $erpOrderId //通过erpId查询订单
     * 查询出库单详情
     * @throws ApiV3Exception
     */
    public function show(string $orderId = null, string $erpOrderId = null)
    {
        if ($orderId === null && $erpOrderId === null) {
            throw new ApiV3Exception('订单ID或者ERP订单ID必须传一个');
        }
        $order = OutboundOrder::query()
            ->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->where('user_id', Auth::user()->id);
        if ($erpOrderId) {
            $order = $order->where('erp_order_id', $erpOrderId)
                ->where('erp_name', User::ERP_DIANXIAOMI);
        } else {
            $order = $order->where('orderId', $orderId);
        }
        $order = $order->withTrashed()->first();
        if (!$order) {
            throw new ApiV3Exception('找不到订单' . $orderId);
        }
        $order->makeHidden(['price_table', 'user']);
        if ($order->order_type == OutboundOrder::TYPE_OUTBOUND_ORDER) {
            // 小包需要的数据
            $order->load(['items.commodity', 'shipTo']);
            $order->getSortDetail();
            return $order;
        } else {
            // 换成 BulkOutboundOrder
            $order = BulkOutboundOrder::withTrashed()->find($order->id);
            $order->load([
                'deliveries.items.newBarcodes',
                'deliveries.items.commodity.storageItems.box.container',
                'deliveries.boxes.packingMaterial',
                'deliveries.shipTo',
            ]);
            $order->makeHidden(['price_table', 'user']);
            $order->deliveries->each(function ($delivery) use ($order) {
                // 分页拿取箱子内的 items
                $delivery->boxesItemsBatch();
                $delivery->current_order = $order;

                $delivery->boxes->each(function ($box) use ($order, $delivery) {
                    $box->current_order = $order;
                    $box->current_delivery = $delivery;
                    $box->label_image_url =
                        $order->order_type == BulkOutboundOrder::TYPE_CUSTOMER_LABEL ? $box->label_image_url : null;
                });
            });

            $packingMaterials = PackingMaterial::query()->where('currency', $order->currency)->get();
            // 这一步将费用等的数据给计算出来，然后开始清除boxes的数据，boxes的数据在另外接口分页进行返回
            $order = json_encode($order);
            $order = json_decode($order, true);
            // 去除delivery 里面的boxes 的数据量，boxes相关的所有数据通过另外接口分页返回给前端
            foreach ($order['deliveries'] as $key => $delivery) {
                unset($order['deliveries'][$key]['boxes']);
                $order['deliveries'][$key]['boxes'] = [];
            }
            return ['order' => $order, 'meta' => compact('packingMaterials')];
        }
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param array $requestParams
     * @param $orderType
     * @throws ApiV3Exception|LogicException
     * 创建出库单
     */
    public function store(array $requestParams, $orderType)
    {
        // 首先要接收 type 参数， 判断是创建小包还是大宗
        if (ShippingOrder::getModelByType($orderType) == OutboundOrder::class) {
            $requestParams['consigneeAddress']['contact_name'] =
                $requestParams['consigneeAddress']['contactName'] ?? '';
            $requestParams['consigneeAddress']['postal_code'] =
                $requestParams['consigneeAddress']['postalCode'] ?? '';
            $addressData = $requestParams['consigneeAddress'];
            $items = $requestParams['items'];
            $orderData = [
                'ref_no'               => $requestParams['refNo'],
                'shop_name'            => $requestParams['shopName'],
                'package_type'         => $requestParams['packageType'],
                'shipping_channel_key' => $requestParams['shippingChannelKey'],
                'is_sigcon'            => $requestParams['isSigcon'], // 是否要求签收 dhl: service -> 'DELCON', 'SIGCON'
                'remark'               => $requestParams['remark'],
                'postal_code'          => $addressData['postalCode'],
                'warehouseId'          => $requestParams['warehouseId'] ?? Auth::user()->default_warehouse,
                'order_type'           => $orderType
            ];
            DB::transaction(function () use ($orderData, $items, $addressData, $orderType) {
                $shippingChannelKey = $orderData['shipping_channel_key'];
                $userId = \auth()->id();
                $warehouseId = $orderData['warehouseId'];

                if (!empty($shippingChannelKey)) {
                    $shippingChannel = ShippingChannel::get(
                        $shippingChannelKey,
                        $userId,
                        $warehouseId,
                        true
                    );

                    if (!$shippingChannel) {
                        throw new ApiV3Exception(
                            __('exceptions.invalid-shipping-channel', ['key' => $shippingChannelKey])
                        );
                    }

                    // 校验仓库是否可用该渠道
                    WarehouseShippingChannel::checkWarehouseBindChannelValid(
                        $warehouseId,
                        $shippingChannel->getAttribute('key')
                    );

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
                    'warehouse_id'          => $warehouseId,
                    'shipping_channel_meta' => $shippingChannelMeta,
                    'order_type'            => $orderType,
                    'is_package'            =>
                        isset($orderData['package_type']) && $orderData['package_type'] != null ? true : false
                ]);

                $order = new OutboundOrder($orderData);

                $order->user_id = $userId;
                $order->save();

                $address = new OrderAddress($addressData);
                $order->shipTo()->save($address);

                foreach ($items as $item) {
                    $commodity = Commodity::where('id', $item['id'])->where('user_id', $userId)->first();
                    if (!$commodity) {
                        throw new ApiV3Exception('产品ID不存在');
                    }
                    $orderItem = new OrderItem();
                    $orderItem->commodity_id = $item['id'];
                    $orderItem->count = $item['count'];

                    $order->items()->save($orderItem);
                }
            });
        } else {
            $warehouseId = $requestParams['warehouseId'];
            $isTransport = $requestParams['isTransport'] ?? false;
            $billThirdParty = $requestParams['billThirdParty'] ?? [];
            $refNo = $requestParams['refNo'] ?? null;
            $deliveries = $requestParams['deliveries'] ?? [];
            if (!empty($deliveries) && count($deliveries) > 1) {
                throw new ApiV3Exception('禁止创建多个发货单');
            }
            $boxes = $requestParams['boxes'] ?? [];
            DB::transaction(function () use (
                $warehouseId,
                $deliveries,
                $boxes,
                $billThirdParty,
                $isTransport,
                $refNo,
                $orderType
            ) {
                $order = new BulkOutboundOrder();

                $order->setBillThirdPartyInOrder($billThirdParty);

                $order->is_transport = $isTransport;
                $order->order_type = $orderType;
                if ($isTransport) {
                    $order->transport_meta = $deliveries;
                }

                $order->warehouse_id = $warehouseId;
                $order->user_id = \auth()->id();
                $order->ref_no = $refNo;
                $order->save();

                if ($order->order_type == BulkOutboundOrder::TYPE_CUSTOMER_LABEL) {
                    $order->createCustomerLabelOrderFromData($boxes, null, $deliveries);
                } elseif ($order->order_type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
                    $order->createBillToThirdOrderFromData($deliveries);
                }
            });
        }
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param array $orderIds
     * @return void
     * @throws LogicException
     * @throws ApiV3Exception
     * 取消出库单
     */
    public function cancel(array $orderIds)
    {
        DB::transaction(function () use ($orderIds) {
            foreach ($orderIds as $orderId) {
                $order = OutboundOrder::query()->where('orderId', $orderId)->first();
                if (!$order) {
                    throw new ApiV3Exception('订单不存在: ' . $orderId);
                }

                if ($order->isTemuOrder()) {
                    throw new ApiV3Exception('该订单目已发送至TEMU，请在TEMU中操作。');
                }
                $orderToDelete = $order->order_type ==
                OutboundOrder::TYPE_OUTBOUND_ORDER ? $order : BulkOutboundOrder::query()->where('orderId', $orderIds)->first();
                if ($orderToDelete->canDelete()) {
                    $orderToDelete->delete();
                } else {
                    throw new ApiV3Exception('该订单目前状态已无法删除，请联系至美通。');
                }
            }
        });
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param $trackingNo
     * @param $params
     * @return void
     * @throws LogicException|ApiV3Exception 更新Tracking
     */
    public function updateTracking($trackingNo, $params)
    {
        $box = OutboundOrderDeliveryBox::query()
            ->whereHas('delivery.order', function ($query) {
                $query->where('user_id', \auth()->id());
            })
            ->where('tracking_no', $trackingNo)
            ->first();

        if (!$box) {
            throw new ApiV3Exception('找不到订单(Box)，请重新确认Tracking');
        }
        $year = date('Y');
        $month = date('m');

        if (isset($params['labelImageFileBase64'])) {
            $extension = Helper::getBase64Extension($params['labelImageFileBase64']);
            $filetype = ['jpg', 'jpeg', 'gif', 'bmp', 'png'];
            $fileKey = '';
            $type = '';
            if ($extension == 'pdf') {
                $fileKey = "label-of-pdfs/{$year}/{$month}/" . Helper::createUuid() . '.' . $extension;
                $type = 'application/pdf';
            }
            if (in_array($extension, $filetype)) {
                $fileKey = "label-of-images/{$year}/{$month}/" . Helper::createUuid() . '.' . $extension;
                $type = 'image/' . $extension;
            }
            if ($fileKey == '' || $type == '') {
                throw new ApiV3Exception('不支持的文件类型');
            }
            $labelImageUrl = Helper::uploadOss($params['labelImageFileBase64'], $fileKey, $type);
            $box->label_image_url = $labelImageUrl;
            $box->save();
        }

        $delivery = $box->delivery;
        if (!$delivery) { /** @phpstan-ignore-line */
            throw new ApiV3Exception('找不到订单(Delivery)，请重新确认Tracking');
        }

        if (isset($params['packingSlipFileBase64'])) {
            $extension = Helper::getBase64Extension($params['packingSlipFileBase64']);
            $fileKey = "packing-slips/{$year}/{$month}/" . Helper::createUuid() . '.' . $extension;
            $filetype = ['jpg', 'jpeg', 'gif', 'bmp', 'png'];
            $type = '';
            if ($extension == 'pdf') {
                $type = 'application/pdf';
            }
            if (in_array($extension, $filetype)) {
                $type = 'image/' . $extension;
            }
            if ($type == '') {
                throw new ApiV3Exception('不支持的文件类型');
            }
            $packingSlipUrl = Helper::uploadOss($params['packingSlipFileBase64'], $fileKey, $type);
            $delivery->packing_slip_url = $packingSlipUrl;
            $delivery->save();
        }
    }
}
