<?php

namespace App\Services\ShippingChannels;

use App\OutboundOrder;
use App\ShippingChannel;

class PacSsChannel extends ShippingChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

        // 不能和其他渠道一起分拣
        $attributes['cant_sort_with_other_channel'] = true;

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * 是否支持退件
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isSupportReturnOrder(): bool
    {
        return true;
    }

    /**
     * 费用项目是否为空
     * 默认 是，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isChargeEmpty(OutboundOrder $order): bool
    {
        if (!$order->getRawOriginal('price_table')) {
            return true;
        }

        return false;
    }

    /**
     * 是否允许执行扣费
     * 默认 是，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canExecCharge(OutboundOrder $order): bool
    {
        if (!$order->getRawOriginal('price_table')) {
            return false;
        }

        return true;
    }

    /**
     * 是否用户自定义渠道
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isUserDefined(): bool
    {
        return true;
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
}
