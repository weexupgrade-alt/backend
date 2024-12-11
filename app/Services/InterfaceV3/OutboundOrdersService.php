<?php

namespace App\Services\InterfaceV3;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\PackingMaterial;
use App\Services\DataType\Scopes\OutboundOrderTypeScope;
use App\ShippingChannel;
use App\ShippingOrder;
use App\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OutboundOrdersService
{
    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $warehouseId //仓库ID
     * @param $startDate //开始时间
     * @param $endDate // 结束时间
     * @param $orderIds // 订单ID
     * @param $request // 请求体参数
     * @return array
     * @throws Exception
     * 查询出库单列表
     */
    public function index(
        $warehouseId,
        $startDate,
        $endDate,
        $orderIds,
        $request
    ): array {
        $baseQuery = OutboundOrder::with([
            'items.commodity',
            'shipTo',
        ])->where('user_id', Auth::user()->id);
        if ($startDate) {
            $from = Carbon::parse($startDate)->startOfDay();
            $to = $endDate ? Carbon::parse($endDate)->endOfDay() : Carbon::now();
            $baseQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($warehouseId) {
            $baseQuery->where('warehouse_id', $warehouseId);
        }

        if ($orderIds) {
            $orderIds = explode(",", $orderIds);
            if (count($orderIds) > 50) {
                throw new Exception('指定订单ID总数不能超过50个');
            }
            $baseQuery->whereIn('orderId', collect($orderIds)->filter());
        }
        return $baseQuery->simplePaginate($request->get('limit', 50))
            ->makeHidden(['price_table', 'user'])->makeVisible('prices_table')->toArray();
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param null $orderId //通过id查询订单
     * @param null $erpOrderId //通过erpId查询订单
     * 查询出库单详情
     * @throws LogicException
     */
    public function show($orderId = null, $erpOrderId = null)
    {
        if (!isset($orderId) && !isset($erpOrderId)) {
            throw new LogicException('订单ID或者ERP订单ID必须传一个');
        }
        $order = OutboundOrder::query()
            ->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->where('user_id', Auth::user()->id);
        if ($erpOrderId) {
            $order = $order->where('erp_order_id', $erpOrderId)
                ->where('erp_name', User::ERP_DIANXIAOMI)->first();
            if (!$order) {
                throw new LogicException('找不到订单');
            }
            return $order->makeHidden(['price_table', 'user'])->makeVisible('prices_table')->toArray();
        } else {
            $order = $order->where('orderId', $orderId);
        }
        $order = $order->withTrashed()->first();
        if (!$order) {
            throw new LogicException('找不到订单' . $orderId);
        }
        $order->makeHidden(['price_table', 'user']);
        if ($order->order_type == OutboundOrder::TYPE_OUTBOUND_ORDER) {
            // 小包需要的数据
            $order->load(['items.commodity', 'shipTo']);
            $order->getSortDetail();
            return $order;
        } else {
            // 换成 BulkOutboundOrder
            $order = BulkOutboundOrder::withTrashed()->where('orderId', $orderId)->first();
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
     * @throws LogicException
     * 创建出库单
     */
    public function store(array $requestParams, $orderType)
    {
        // 首先要接收 type 参数， 判断是创建小包还是大宗
        if (ShippingOrder::getModelByType($orderType) == OutboundOrder::class) {
            $addressData = $requestParams['consigneeAddress'];
            $items = $requestParams['items'];
            $orderData = [
                'ref_no'               => $requestParams['refNo'],
                'shop_name'            => $requestParams['shopName'],
                'package_type'         => $requestParams['packageType'],
                'shipping_channel_key' => $requestParams['shippingChannelKey'],
                'is_sigcon'            => $requestParams['isSigcon'], // 是否要求签收 dhl: service -> 'DELCON', 'SIGCON'
                'remark'               => $requestParams['remark'],
                'order_type'           => $orderType
            ];

            DB::transaction(function () use ($orderData, $items, $addressData, $orderType) {
                $shippingChannelKey = $orderData['shipping_channel_key'];
                $userId = \auth()->id();
                $warehouseId = Auth::user()->default_warehouse;

                if (!empty($shippingChannelKey)) {
                    $shippingChannel = ShippingChannel::get(
                        $shippingChannelKey,
                        $userId,
                        $warehouseId,
                        true
                    );

                    if (!$shippingChannel) {
                        throw new LogicException(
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
                        throw new LogicException('产品ID不存在');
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
                throw new LogicException('禁止创建多个发货单');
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
                } else {
                    $order->createOrderFromData($deliveries, $isTransport);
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
     * 取消出库单
     */
    public function cancel(array $orderIds)
    {
        DB::transaction(function () use ($orderIds) {
            foreach ($orderIds as $orderId) {
                $order = OutboundOrder::query()->where('orderId', $orderId)->first();
                if (!$order) {
                    throw new LogicException('订单不存在: ' . $orderId);
                }

                if ($order->isTemuOrder()) {
                    throw new LogicException('该订单目已发送至TEMU，请在TEMU中操作。');
                }
                $orderToDelete = $order->order_type ==
                OutboundOrder::TYPE_OUTBOUND_ORDER ? $order : BulkOutboundOrder::query()->where('orderId', $orderIds)->first();
                if ($orderToDelete->canDelete()) {
                    $orderToDelete->delete();
                } else {
                    throw new LogicException('该订单目前状态已无法删除，请联系至美通。');
                }
            }
        });
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param $params
     * @return void
     * @throws LogicException
     * 更新Tracking
     */
    public function updateTracking($params)
    {
        $box = OutboundOrderDeliveryBox::query()
            ->whereHas('delivery.order', function ($query) {
                $query->where('user_id', \auth()->id());
            })
            ->where('tracking_no', $params['trackingNo'])
            ->first();

        if (!$box) {
            throw new LogicException('找不到订单(Box)，请重新确认Tracking');
        }
        $year = date('Y');
        $month = date('m');

        if (isset($params['labelImage'])) {
            $extension = Helper::getBase64Extension($params['labelImage']);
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
                throw new LogicException('不支持的文件类型');
            }
            $labelImageUrl = Helper::uploadOss($params['labelImage'], $fileKey, $type);
            $box->label_image_url = $labelImageUrl;
            $box->save();
        }

        $delivery = $box->delivery;
        if (!$delivery) { /** @phpstan-ignore-line */
            throw new LogicException('找不到订单(Delivery)，请重新确认Tracking');
        }

        if (isset($params['packingSlip'])) {
            $extension = Helper::getBase64Extension($params['packingSlip']);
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
                throw new LogicException('不支持的文件类型');
            }
            $packingSlipUrl = Helper::uploadOss($params['labelImage'], $fileKey, $type);
            $delivery->packing_slip_url = $packingSlipUrl;
            $delivery->save();
        }
    }
}
