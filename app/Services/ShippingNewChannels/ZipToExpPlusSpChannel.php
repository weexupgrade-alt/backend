<?php

namespace App\Services\ShippingNewChannels;

use App\ShippingNewChannel;

class ZipToExpPlusSpChannel extends ShippingNewChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }
}
