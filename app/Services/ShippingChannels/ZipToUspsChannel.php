<?php

namespace App\Services\ShippingChannels;

use App\ShippingChannel;

class ZipToUspsChannel extends ShippingChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        // 是否取最大重量为扫描重量
        $attributes['lager_weight_as_scan_weight'] = true;

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }
}
