<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;

class ZipToExpPlusSpChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'ZIPTO_EXP_PLUS_SP';
    public string $class = 'US_EXP';
    protected string $name = 'ZIPTO EXP PLUS SP';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = '至美通自营指定大包';
    protected string $english_name = 'ZIPTO EXP PLUS SP';
    protected string $api = 'zipto_exp';
    protected string $price_table = 'zipto_exp_plus_sp';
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
