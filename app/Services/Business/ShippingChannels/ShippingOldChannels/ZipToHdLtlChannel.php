<?php

namespace App\Services\Business\ShippingChannels\ShippingOldChannels;

use App\ShippingOldChannel;

class ZipToHdLtlChannel extends ShippingOldChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * 是否可以手动修改订单
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canEditOrderManually(): bool
    {
        return true;
    }

    /**
     * 是否可以和其他渠道一起分拣
     * 默认 可以，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canSortWithOhterChannel(): bool
    {
        return false;
    }

    /**
     * 是否单独计算燃油附加费
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function calcFuelSurchargeSeparate(): bool
    {
        return true;
    }
}
