<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;

class UspsFcPackageChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $class = 'US_USPS';
    public string $key = 'USPS_FC_PACKAGE';
    protected string $name = 'United State Postal Service';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = '美国邮政小包';
    protected string $english_name = 'USPS First Class (Package)';
    protected string $api = 'kcl_usps';
    protected string $price_table = 'usps_fc_pkg';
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
