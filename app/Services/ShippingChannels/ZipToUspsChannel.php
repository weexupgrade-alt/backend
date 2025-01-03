<?php

namespace App\Services\ShippingChannels;

use App\OutboundOrder;
use App\ShippingChannel;

class ZipToUspsChannel extends ShippingChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * 计算扫描「实际」重量
     * 取最大重量为扫描重量
     * @return mixed
     */
    public function calcActualWeight(OutboundOrder $order, $actualWeight): mixed
    {
        if ($order->weight) {
            $actualWeight = max($actualWeight, $order->weight);
        }

        return $actualWeight;
    }
}
