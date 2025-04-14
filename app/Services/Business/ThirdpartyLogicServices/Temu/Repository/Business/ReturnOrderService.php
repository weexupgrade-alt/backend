<?php

namespace App\Services\Business\ThirdpartyLogicServices\Temu\Repository\Business;

use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;

class ReturnOrderService
{
    public static array $rules = [
        'ref_no' => 'required|string',
        'package_type' => 'nullable|string',
        'shipping_channel_key' => 'required|string',
        'remark' => 'nullable|string',
        'user_id' => 'required|numeric',
        'warehouse_id' => 'nullable|numeric',
        'address' => 'required|array',
        'address.country' => 'string',
        'address.state' => 'string',
        'address.city' => 'string',
        'address.postal_code' => 'alpha_dash',
        'address.contact_name' => 'string',
        'address.phone' => 'alpha_dash',
        'address.email' => 'email',
        'address.street1' => 'string',
        'address.street2' => 'nullable|string',
        'items' => 'required|array',
        'items.*.key' => 'required|numeric',
        'items.*.count' => 'required|numeric',
    ];

    /**
     * @desc 创建系统内部退货入库单
     * @param $preData
     * @return ReturnOrder
     */
    public static function store($preData): ReturnOrder
    {
        $data = validator($preData, self::$rules)->validate();

        $order = new ReturnOrder($data);
        $order->user_id = $data['user_id'];
        $order->save();

        $address = new OrderAddress($data['address']);
        $order->shipFrom()->save($address);

        foreach ($data['items'] as $item) {
            $id = $item['key'];
            $count = $item['count'];

            $orderItem = new OrderItem();
            $orderItem->commodity_id = $id;
            $orderItem->count = $count;

            $order->items()->save($orderItem);
        }
        return $order;
    }
}
