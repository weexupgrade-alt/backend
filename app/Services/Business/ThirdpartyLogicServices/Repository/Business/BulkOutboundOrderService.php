<?php

namespace App\Services\Business\ThirdpartyLogicServices\Repository\Business;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;

class BulkOutboundOrderService
{
    public static array $rules = [
        'custom' => [
            'ref_no' => 'nullable|string',
            'is_transport' => 'required|boolean',
            'order_type' => 'required|string',
            'user_id' => 'required|numeric',
            'warehouse_id' => 'required|numeric',
            'remark' => 'nullable|string',
        ],
        'deliveries' => [
            'deliveries' => 'required|array',
            'deliveries.reference_1' => 'required|alpha_dash',
        ],
        'boxes' => [
            'boxes' => 'required|array',
        ],
    ];

    /**
     * 创建大宗三方出库单
     * 根据传入的 type 进行不同的处理
     * @throws LogicException
     */
    public static function store($preData): BulkOutboundOrder|null
    {
        if (!isset($preData['order_type']) || !in_array($preData['order_type'], [OutboundOrder::TYPE_CUSTOMER_LABEL, OutboundOrder::TYPE_BILL_TO_THIRD])) {
            throw new LogicException(Helper::trans('temu.bulk-outbound-order-service.store.unknown-order-type'));
        }
        if ($preData['order_type'] == BulkOutboundOrder::TYPE_CUSTOMER_LABEL) {
            return self::storeCustomerLabel($preData);
        }
        return null;
    }
    /**
     * 创建大宗三方出库单
     * @throws LogicException
     */
    public static function storeCustomerLabel($preData): BulkOutboundOrder
    {
        // 验证规则
        $rules = array_merge(self::$rules['custom'], self::$rules['deliveries'], self::$rules['boxes']);
        $data = validator($preData, $rules)->validate();

        $order = new BulkOutboundOrder();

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
            'items' => $box['items'],
            'tracking_no' => $box['tracking_no'],
            'label_image_url' => $box['label_image_url'] ?? null,
            'label_image_base64' => $box['label_image_base64'] ?? null,
            'package_type' => $box['package_type'] ?? null,
            'reference_1' => $reference_1,
        ]);
        return $order;
    }
}
