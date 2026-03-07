<?php

namespace App\Services\Business\OutboundOrder\Scan\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotOrderJobTask;
use App\OutboundOrder;
use App\PackingMaterial;
use App\Services\Business\OutboundOrder\Scan\Validator\ScanOutboundOrderValidate;
use App\Services\Business\ServiceAbstract;
use App\ShippingChannel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ScanOutboundOrderService extends ServiceAbstract
{
    public array $rules = [
        ScanOutboundOrderValidate::class,
    ];

    /**
     * @throws LogicException
     */
    protected function run(): OutboundOrder
    {
        $id = $this->data['id'];
        /** @var OutboundOrder|null $order */
        $order = OutboundOrder::query()->find($id);
        if (!$order) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
        }

        if ($order->isTransfer()) {
            throw new LogicException(Helper::trans('scan-order.update.invalid-order-type'));
        }

        // 检查商品重量是否匹配渠道要求
        $actualWeight = $this->data['actual_weight'] ?? null;

        // ZIPTO_USPS渠道 客户传的重量与实际重量 取大的重量为扫描重量
        /** @var ShippingChannel|null $shippingChannel */
        $shippingChannel = $order->getShippingChannel();
        if ($shippingChannel) {
            $actualWeight = $shippingChannel->calcActualWeight($order, $actualWeight);
        }

        $actualLength = $this->data['actual_length'] ?? null;
        $actualWidth = $this->data['actual_width'] ?? null;
        $actualHeight = $this->data['actual_height'] ?? null;

        if (!$actualLength || !$actualWidth || !$actualHeight) {
            if ($order->has_volume_weight && $order->isNotSingle()) {
                throw new LogicException(Helper::trans('scan-order.update.require-dimensions', ['channel' => $order->shipping_channel_key]));
            }
            $actualLength = $actualHeight = $actualWidth = null;
        } else {
            if (!is_numeric($actualLength) || !is_numeric($actualWidth) || !is_numeric($actualHeight)) {
                throw new LogicException(Helper::trans('scan-order.update.invalid-dimensions'));
            }

            [$actualLength, $actualWidth, $actualHeight] = Helper::fixAllDimensions(
                (float)$actualLength,
                (float)$actualWidth,
                (float)$actualHeight,
                'scan-order',
                $order
            );
            if (!Helper::isDimensionsCorrect($actualLength, $actualWidth, $actualHeight)) {
                [$actualLength, $actualWidth, $actualHeight] = Helper::dimensionsCorrect($actualLength, $actualWidth, $actualHeight);
            }
        }

        if (
            $actualWeight > pow(10, 8) ||
            $actualHeight > pow(10, 8) ||
            $actualWidth > pow(10, 8) ||
            $actualLength > pow(10, 8)
        ) {
            throw new LogicException(Helper::trans('scan-order.update.exceed-max-value'));
        }

        $order->validateOrderItems();

        // 扫描的产品信息
        $scanOrderItems = $this->data['order_items'] ?? null;
        $order->validateScanOrderItems($scanOrderItems);

        $material = null;
        $materialId = $this->data['material_id'] ?? '';

        if (!$materialId && $order->package_type) {
            throw new LogicException(Helper::trans('scan-order.update.customer-request-package'));
        } elseif ($materialId) {
            $material = PackingMaterial::find($materialId);
            if (!$order->isCorrectPackage($material)) {
                throw new LogicException(Helper::trans('scan-order.update.package-mismatch', [
                    'required' => $order->getPackageTypeName(),
                    'selected' => "{$material->getNameByLanguage()}($material->barcode)"
                ]));
            }
            if (!$order->isMaterialMatchCurrency($material)) {
                throw new LogicException(Helper::trans('scan-order.update.package-currency-mismatch', [
                    'currency' => $order->warehouse->currency,
                ]));
            }
        }

        DB::transaction(function () use (
            &$order,
            $material,
            $actualWeight,
            $actualLength,
            $actualWidth,
            $actualHeight
        ) {
            if ($material) {
                $order->packing_charge = $material->charge;
                $order->package_id = $material->id;
                if ($order->isSingle()) {
                    if ($material->type === OutboundOrder::PACKAGE_TYPE_BOX) { # 如果是 box，实际尺寸使用包材尺寸 ； 非 box 的包材，实际尺寸使用产品尺寸
                        $order->actual_height = $material->height;
                        $order->actual_width = $material->width;
                        $order->actual_length = $material->length;
                    }
                    $order->actual_weight = $order->weight;
                } else {
                    $order->actual_height = $actualHeight ? $actualHeight : $material->height;
                    $order->actual_width = $actualWidth ? $actualWidth : $material->width;
                    $order->actual_length = $actualLength ? $actualLength : $material->length;
                    $order->actual_weight = $actualWeight;
                }
            } else {
                $order->packing_charge = 0;
                $order->package_id = 0;
                $order->actual_height = $actualHeight;
                $order->actual_width = $actualWidth;
                $order->actual_length = $actualLength;
                $order->actual_weight = $actualWeight;
            }

            $shippingChannelTransform = null;
            if (!$order->isThird()) {
                $shippingChannelTransform = $order->shippingChannelTransform([
                    'weight' => $order->actual_weight ? $order->actual_weight : $order->weight,
                    'length' => $actualLength,
                    'width' => $actualWidth,
                    'height' => $actualHeight,
                ]);
            }

            if (!isset($order->priceTable['sum'])) {
                throw new LogicException(Helper::trans('scan-order.update.cannot-calculate-price'));
            }

            if ($shippingChannelTransform) {
                $order->shipping_channel_key = $shippingChannelTransform['charge_shipping_channel'];
                $meta = ['shipping_channel_transform' => $shippingChannelTransform];
                $order->meta = $order->meta ? array_merge($order->meta, $meta) : $meta;
            }

            $order->scan_order_at = Carbon::now();
            $order->dimension_unit = 'cm';
            $order->save();

            // 标记对应机器人作业已出库
            RobotOrderJobTask::orderOutbound($order->id);
            // 标记混合拣货作业已出库
            HybridPickingOrderJobTask::orderOutbound($order->id);

            if (!is_null($order->deleted_at)) {
                $order->restore();
            }

            if ($order->canRunEvent('check_finish')) {
                $order->runEvent('check_finish');
            }
        });

        return $order;
    }
}
