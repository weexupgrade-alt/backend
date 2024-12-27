<?php

namespace App\Services\ShippingChannels;

use App\ShippingChannel;

class ZipToHdLtlChannel extends ShippingChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        // 是否可以手动修改订单
        $attributes['can_edit_order_manually'] = true;
        // 不能和其他渠道一起分拣
        $attributes['cant_sort_with_other_channel'] = true;
        // 是否单独计算燃油附加费
        $attributes['calc_fuel_surcharge_separate'] = true;

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }
}
