<?php

namespace App\Services\Business\ThirdpartyLogicServices\Repository\Business;

use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\ShippingOrder;
use Illuminate\Validation\ValidationException;

class TransferOrderService
{
    public static array $rules = [
        'is_transport' => 'required|boolean',
        'order_type'   => 'required|string',
        'user_id'      => 'required|numeric',
        'warehouse_id' => 'required|numeric',
        'ref_no'       => 'nullable|string',
        'commodities'  => 'required|array',
        'boxes'        => 'nullable|array',
        'form_data'    => 'required|array',

    ];

    public static array $messages = [
        'is_transport.required' => 'IsTransport is required.',
        'is_transport.boolean'  => 'IsTransport must be a boolean.',
        'order_type.required'   => 'OrderType is required.',
        'order_type.string'     => 'OrderType must be a string.',
        'user_id.required'      => 'UserId is required.',
        'user_id.numeric'       => 'UserId must be a number.',
        'warehouse_id.required' => 'WarehouseId is required.',
        'warehouse_id.numeric'  => 'WarehouseId must be a number.',
        'ref_no.string'         => 'RefNo must be a string.',
        'commodities.required'  => 'Commodities is required.',
        'commodities.array'     => 'Commodities must be an array.',
        'boxes.array'           => 'Boxes must be an array.',
        'form_data.required'    => 'FormData is required.',
        'form_data.array'       => 'FormData must be an array.',

    ];


    /**
     * 创建至美通批量中转出库单
     *
     * @param  array  $data  原始输入数据
     *
     * @return OutboundOrder 创建的出库单模型
     * @throws LogicException 业务异常
     */
    public static function store(array $data): OutboundOrder
    {
        if (!isset($data['order_type']) || $data['order_type'] != ShippingOrder::TYPE_TRANSFER) {
            throw new LogicException(Helper::trans('temu.bulk-outbound-order-service.store.unknown-order-type'));
        }

        return self::storeTransfer($data);
    }


    /**
     * 创建至美通批量中转出库单
     *
     * @param  array  $preData  预处理后的数据
     *
     * @return OutboundOrder 创建的出库单模型
     * @throws LogicException 业务异常
     * @throws ValidationException 验证异常
     */
    public static function storeTransfer(array $preData): OutboundOrder
    {
        try {
            $data = validator($preData, self::$rules, self::$messages)->validate();
        } catch (ValidationException $e) {
            throw new LogicException($e->validator->errors()->first());
        }

        $order = new OutboundOrder();
        $order->is_transport = $data['is_transport'];
        $order->order_type = $data['order_type'];
        $order->warehouse_id = $data['warehouse_id'];
        $order->user_id = $data['user_id'];
        $order->ref_no = $data['ref_no'] ?? null;
        $order->save();

        $order->createOrderFromData($data['commodities'], $data['boxes'], $data['form_data'], $data['is_transport']);

        return $order;
    }
}
