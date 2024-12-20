<?php

namespace App\Services\ShippingChannels;

use App\ReturnOrder;
use App\ShippingChannel;
use App\ShippingOrderInterface;

class UpsGrdChannel extends ShippingChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        // 是否收取旺季住宅地址收费
        $attributes['support_residential_extra_price'] = 'true';

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    public function getShippingPrice(ShippingOrderInterface $order)
    {
        $shippingCharge = parent::getShippingPrice($order);

        // 使用 UPS Ground 渠道退件 价格固定加 1.5
        $class = get_class($order);
        if (ReturnOrder::class == $class || strpos($class, 'ReturnOrder') !== false) {
            $shippingCharge += 1.5;
        }

        return $shippingCharge;
    }
}
