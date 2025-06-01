<?php

namespace App\Services\Business\ShippingChannels\ShippingOldChannels;

use App\ShippingOldChannel;

class ZipToExpPlusSpChannel extends ShippingOldChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }
}
