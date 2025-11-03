<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\OutboundOrder;
use App\ShippingChannel;
use App\ShippingOrderInterface;

class PacSsChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'USER'; // 默认国家为美国
    public string $key = 'PAC_SS';
    public string $class = 'USER_DEFINED';
    protected string $name = 'PAC Special Service';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = '自选特殊渠道';
    protected string $english_name = 'PAC Special Service';
    protected string $api = 'void';

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        $this->attributes = $attributes;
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
     * @return bool
     * 是否设置了区域表
     */
    public function isSetZoneTable(): bool
    {
        return false;
    }

    /**
     * @return bool
     * 是否设置了价格表
     */
    public function isSetPriceTable(): bool
    {
        return false;
    }
}
