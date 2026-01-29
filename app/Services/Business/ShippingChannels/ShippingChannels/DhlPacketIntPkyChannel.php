<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;

class DhlPacketIntPkyChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'DHL_PACKET_INT_PKY';
    public string $class = 'US_DHL';// 渠道分类
    protected string $name = 'DHL_PACKET_INT_PKY';
    protected string $chinese_name = 'DHL_PACKET_INT_PKY';
    protected string $english_name = 'DHL_PACKET_INT_PKY';
    protected string $api = 'dhl';
    protected string $zone_table = 'dhl_parcel_int_pky_zone';
    protected string $price_table = 'dhl_parcel_int_pky';
    protected $tracking_url = 'https://webtrack.dhlglobalmail.com/?trackingnumber=';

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
