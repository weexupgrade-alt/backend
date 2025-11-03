<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\OutboundOrder;
use App\ShippingChannel;
use App\ShippingOrderInterface;

class ZipToUspsChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'ZIPTO_USPS';
    public string $class = 'US_EXP';
    protected string $name = 'ZIPTO USPS';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = '至美通邮政专线';
    protected string $english_name = 'ZIPTO Post Special Service';
    protected string $api = 'kcl_usps';
    protected string $price_table = 'zipto_usps';
    protected string $zone_table = 'usps_zone';

    public function applyConfig(array $attributes): void
    {
        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * 计算扫描「实际」重量
     * 取最大重量为扫描重量
     * @param OutboundOrder $order
     * @param $actualWeight
     * @return mixed
     */
    public function calcActualWeight(OutboundOrder $order, $actualWeight): mixed
    {
        if ($order->weight) {
            $actualWeight = max($actualWeight, $order->weight);
        }

        return $actualWeight;
    }
}
