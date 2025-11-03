<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;

class EPaqStandardChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'E-PAQ-STANDARD';
    public string $class = 'US_ASENDIA';
    protected string $name = 'E-PAQ-STANDARD';
    protected string $chinese_name = 'E-PAQ-STANDARD';
    protected string $english_name = 'E-PAQ-STANDARD';
    protected string $api = 'asendia';
    protected string $zone_table = 'asendia_e_paq_zone';
    protected string $price_table = 'asendia_e_paq_standard';
    protected $tracking_url = 'https://a1.asendiausa.com/tracking/?trackingnumber=';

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
