<?php

namespace App\Services\ShippingChannels;

use App\ShippingChannel;

class DhlEcExpPlusChannel extends ShippingChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        // 是否可以转换渠道
        $attributes['can_transform_package'] = true;

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }
}
