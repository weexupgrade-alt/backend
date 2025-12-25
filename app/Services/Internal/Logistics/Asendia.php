<?php

namespace App\Services\Internal\Logistics;

use App\WeightConverter;
use Carbon\Carbon;

class Asendia extends LogisticsService
{
    public const CHANNEL_NAME = 'asendia';

    public function getMeta()
    {
        return [
            'default' => [
                "timestamp" => Carbon::now(),
                "warehouse_id" => $this->order->getWarehouseId(),
                "orderId" => $this->order->getOrderId(),
                "orderNumber" => $this->order->getOrderId(),
                "processingLocation" => "ORD",
                "dispatchNumber" => "0",
                "contentType" => "G",
                "includeRate" => true,
            ],
            'shipFrom' => [],
            'shipTo' => [],
            'package' => [
                "totalPackageValue" => $this->getPackageTotalValue(),
                "currencyType" => "USD",
                "productCode" => $this->params['ProductCode'],
            ],
        ];
    }

    protected function getPackageWeightUnits()
    {
        return 'kg';
    }

    protected function getPackageWeight(bool $saveOrder = true)
    {
        $labelWeight = $this->order->weight * static::LABEL_WEIGHT_COEFFICIENT;
        //三方直连的订单 0.9那个系数变成1 也就是没系数 所有渠道都生效
        /** @psalm-suppress NoInterfaceProperties */
        if ($this->order->order_type == \App\OutboundOrder::TYPE_BILL_TO_THIRD) { /** @phpstan-ignore-line */
            $labelWeight = $this->order->weight; /** @phpstan-ignore-line */
        }
        $weight = $this->getWeightConverter($labelWeight, 'g')->getWeightInUnit($this->getPackageWeightUnits());
        // @wangdeer 校验 label 一致性时，不保存订单「因为获取 label 时已经保存过了，如果再保存会导致 updating 事件循环调用，造成死循环」
        if ($saveOrder) {
            $this->saveLabelWeight($labelWeight);
        }
        return [
            "units" => $this->getPackageWeightUnits(),
            "value" => $weight,
        ];
    }

    protected function getPackageId(bool $saveOrder = true)
    {
        return $this->order->orderId;
    }
}
