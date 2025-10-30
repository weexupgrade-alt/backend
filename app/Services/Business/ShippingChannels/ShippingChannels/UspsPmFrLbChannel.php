<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;

class UspsPmFrLbChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'USPS_PM_FR_LB';
    public string $class = 'US_USPS';
    protected string $name = 'United State Postal Service';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = '美国邮政PM大号盒子';
    protected string $english_name = 'USPS Priority Mail Flat Rate Large Box';
    protected string $api = 'endicia';
    protected string $price_table = 'usps_pm';
    protected string $zone_table = 'usps_zone';
    protected $tracking_url = 'https://tools.usps.com/go/TrackConfirmAction?tLabels=';

    /**
     * @param $trackingNo
     * @return string 获取跟踪链接
     * 获取跟踪链接
     */
    public function getTrackingUrl($trackingNo): string
    {
        return $this->tracking_url . $trackingNo;
    }

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        $attributes['tracking_url'] = $this->tracking_url;

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }
}
