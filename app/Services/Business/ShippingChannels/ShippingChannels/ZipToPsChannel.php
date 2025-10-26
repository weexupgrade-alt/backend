<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;

class ZipToPsChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'ZIPTO_PS';
    public string $class = 'US_OSM';
    protected string $name = 'ZIPTO Parcel Select';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = '至美通自营虚拟仓大包';
    protected string $english_name = 'ZIPTO Parcel Select';
    protected string $api = 'osm';
    protected string $price_table = 'zipto_ps';
    protected string $zone_table = 'osm_zone';
    protected $tracking_url = 'http://osmart.osmworldwide.us/tracking/results?trackingNumbers=';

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
