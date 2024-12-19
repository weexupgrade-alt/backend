<?php

namespace App\Services\ShippingChannels;

use App\ShippingChannel;

class UpsMailInnovationsReturnChannel extends ShippingChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }
}
