<?php

namespace App\Services\Business\ThirdpartyLogicServices\Repository\Business;

use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use Illuminate\Validation\ValidationException;

class CustomerLabelOrderService
{
    public static array $rules = [
        'custom'     => [
            'ref_no'       => 'nullable|string',
            'is_transport' => 'required|boolean',
            'order_type'   => 'required|string',
            'user_id'      => 'required|numeric',
            'warehouse_id' => 'required|numeric',
            'remark'       => 'nullable|string',
        ],
        'deliveries' => [
            'deliveries'             => 'required|array',
            'deliveries.reference_1' => 'required|alpha_dash',
        ],
        'boxes'      => [
            'boxes' => 'required|array',
        ],
    ];

    public static array $messages = [
        'custom'     => [
            'ref_no.string'         => 'RefNo must be a string.',
            'is_transport.required' => 'IsTransport is required.',
            'is_transport.boolean'  => 'IsTransport must be a boolean.',
            'order_type.required'   => 'OrderType is required.',
            'order_type.string'     => 'OrderType must be a string.',
            'user_id.required'      => 'UserId is required.',
            'user_id.numeric'       => 'UserId must be a number.',
            'warehouse_id.required' => 'WarehouseId is required.',
            'warehouse_id.numeric'  => 'WarehouseId must be a number.',
            'remark.string'         => 'Remark must be a string.',
        ],
        'deliveries' => [
            'deliveries.required'               => 'Deliveries is required.',
            'deliveries.array'                  => 'Deliveries must be an array.',
            'deliveries.reference_1.required'   => 'Reference1 is required.',
            'deliveries.reference_1.alpha_dash' => 'Reference1 must contain only letters, numbers, dashes and underscores.',
        ],
        'boxes'      => [
            'boxes.required' => 'Boxes is required.',
            'boxes.array'    => 'Boxes must be an array.',
        ],
    ];

    /**
     * 创建大宗三方出库单
     * 根据传入的 type 进行不同的处理
     *
     * @throws LogicException
     */
    public static function store($preData): OutboundOrder|null
    {
        if (!isset($preData['order_type']) || !in_array($preData['order_type'], [OutboundOrder::TYPE_CUSTOMER_LABEL, OutboundOrder::TYPE_BILL_TO_THIRD])) {
            throw new LogicException(Helper::trans('temu.bulk-outbound-order-service.store.unknown-order-type'));
        }
        if ($preData['order_type'] == OutboundOrder::TYPE_CUSTOMER_LABEL) {
            return self::storeCustomerLabel($preData);
        }
        return null;
    }

    /**
     * 创建大宗三方出库单
     *
     * @throws LogicException
     */
    public static function storeCustomerLabel($preData): OutboundOrder
    {
        // 验证规则
        $rules = array_merge(self::$rules['custom'], self::$rules['deliveries'], self::$rules['boxes']);
        try {
            $data = validator($preData, $rules, self::$messages)->validate();
        } catch (ValidationException $e) {
            throw new LogicException($e->validator->errors()->first());
        }

        $order = new OutboundOrder();

        $isTransport = $data['is_transport'];
        $warehouseId = $data['warehouse_id'];
        $deliveries = $data['deliveries'];
        $boxes = $data['boxes'];

        $order->is_transport = $isTransport;
        if ($isTransport) {
            $order->transport_meta = $deliveries;
        }
        $order->warehouse_id = $warehouseId;
        $order->user_id = $data['user_id'];
        $order->order_type = $data['order_type'];
        $order->ref_no = $data['ref_no'];
        $order->save();

        if (count($boxes) > 1) {
            throw new LogicException(Helper::trans('temu.bulk-outbound-order-service.store-customer-label.single-box-only'));
        }
        $reference_1 = $deliveries ? $deliveries['reference_1'] : null;
        $box = $boxes[0];
        $order->createCustomerLabelOrderFromData([
            'items'              => $box['items'],
            'tracking_no'        => $box['tracking_no'],
            'label_image_url'    => $box['label_image_url'] ?? null,
            'label_image_base64' => $box['label_image_base64'] ?? null,
            'package_type'       => $box['package_type'] ?? null,
            'reference_1'        => $reference_1,
        ]);
        return $order;
    }
}
