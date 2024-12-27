<?php

namespace App\Services\ShippingChannels;

use App\ShippingChannel;

class PacSsChannel extends ShippingChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        // 是否用户自定义渠道
        $attributes['is_user_defined'] = true;

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }
}
