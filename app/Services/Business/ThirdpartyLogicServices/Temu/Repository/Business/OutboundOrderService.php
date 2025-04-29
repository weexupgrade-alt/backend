<?php

namespace App\Services\Business\ThirdpartyLogicServices\Temu\Repository\Business;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\ShippingChannel;

class OutboundOrderService
{
    public static array $rules = [
        'ref_no' => 'required|string',
        'shop_name' => 'nullable|string',
        'is_sigcon' => 'required|boolean',
        'package_type' => 'nullable|string',
        'shipping_channel_key' => 'required|string',
        'user_id' => 'required|numeric',
        'warehouse_id' => 'required|numeric',
        'remark' => 'nullable|string',
        'address' => 'required|array',
        'address.country' => 'string',
        'address.state' => 'string',
        'address.city' => 'string',
        'address.postal_code' => 'string',
        'address.contact_name' => 'string',
        'address.street1' => 'string',
        'address.street2' => 'nullable|string',
        'items' => 'required|array',
        'items.*.key' => 'required|numeric',
        'items.*.count' => 'required|numeric',
    ];


    /**
     * 创建小包头程出库单
     * @throws LogicException
     */
    public static function store($preData): OutboundOrder
    {
        $data = validator($preData, self::$rules)->validate();
        $userId = $data['user_id'];
        $shippingChannelKey = $data['shipping_channel_key'];
        $warehouseId = $data['warehouse_id'];
        $shippingChannelMeta = null;
        $shippingChannel = null;
        if (!empty($shippingChannelKey)) {
            $shippingChannel = ShippingChannel::get(
                $shippingChannelKey,
                $userId,
                $warehouseId,
                true
            );

            if (!$shippingChannel) {
                throw new LogicException(Helper::trans('outbound-order-service.store.channel-not-exist'), 99);
            }
            // 校验仓库是否可用该渠道
            WarehouseShippingChannel::checkWarehouseBindChannelValid($warehouseId, $shippingChannel->getAttribute('key'));

            if ($shippingChannel->getSigconPrice()) {
                $shippingChannelMeta = ['service' => ShippingChannel::SERVICE_DELCON];

                if (isset($data['is_sigcon']) && $data['is_sigcon']) {
                    $shippingChannelMeta = ['service' => ShippingChannel::SERVICE_SIGCON];
                }
            }

            $shippingChannel->validateMeta($shippingChannelMeta);
        }
        $data['shipping_channel_meta'] = $shippingChannelMeta;
        $data['is_package'] = isset($data['package_type']) && $data['package_type'] != null ? true : false;

        $order = new OutboundOrder($data);

        $order->user_id = $userId;
        $order->order_type = OutboundOrder::TYPE_OUTBOUND_ORDER;
        $order->save();

        $address = new OrderAddress($data['address']);
        $order->shipTo()->save($address);

        foreach ($data['items'] as $item) {
            $commodity = Commodity::where('id', $item['key'])->where('user_id', $userId)->first();
            if (!$commodity) {
                throw new LogicException(Helper::trans('outbound-order-service.store.commodity-id-not-exist'), 99);
            }

            $orderItem = new OrderItem();
            $orderItem->commodity_id = $item['key'];
            $orderItem->count = $item['count'];

            $order->items()->save($orderItem);
        }
        if ($shippingChannel != null) {
            $shippingChannel->verifyOrderShippingLimits($order);
        }
        return $order;
    }
}
