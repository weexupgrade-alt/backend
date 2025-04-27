<?php

namespace App\Services\Business\ShippingChannels\ShippingNewChannels;

use App\ShippingNewChannel;

class DhlPacketIntPkyChannel extends ShippingNewChannel
{
    protected $attributes;
    protected string $name = 'DHL_PACKET_INT_PKY';
    protected string $chinese_name = 'DHL_PACKET_INT_PKY';
    protected string $english_name = 'DHL_PACKET_INT_PKY';
    protected string $api = 'dhl';
    protected string $zone_table = 'dhl_parcel_int_pky_zone';
    protected string $price_table = 'dhl_parcel_int_pky';
    protected string $tracking_url = 'https://webtrack.dhlglobalmail.com/?trackingnumber=';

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
        $attributes['weight_limit_unit'] = $this->getWeightLimitUnit();
        $attributes['busy_season_time_slot'] = $this->getBusySeasonTimeSlot();
        $attributes['busy_season_price'] = $this->getBusySeasonPrice();
        $attributes['residential_extra_time'] = $this->getResidentialExtraTime();
        $attributes['residential_extra_price'] = '0';
        $attributes['label_watermark_params'] = $this->getLabelWatermarkParams();
        $attributes['tracking_url'] = $this->tracking_url;
        $attributes['volume_equation'] = $this->getVolumeEquation();
        $attributes['volume_limit'] = $this->getVolumeLimit();
        $attributes['dimension_limit_unit'] = $this->getDimensionLimitUnit();
        $attributes['international_channel'] = $this->isInternationalChannel();
        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * @return bool
     * 是否是DHL渠道
     */
    public function isDHL(): bool
    {
        return true;
    }

    /**
     * 是否是国际渠道
     * @return bool
     */
    public function isInternationalChannel(): bool
    {
        return true;
    }

    /**
     * 获取物流查询公司
     * 默认 null，子类可根据具体渠道需求重写
     * @return string|null
     */
    public function getTrackingQueryCompany(): ?string
    {
        return 'dhl';
    }

    /**
     * @return array
     * 旺季时间段
     */
    public function getBusySeasonTimeSlot(): array
    {
        return [
            'start_at' => date('Y') . '-01-01',
            'end_at'   => date('Y') . '-12-31', // 截止日期是计算到了当天最后一毫秒
        ];
    }

    /**
     * @return array
     * 旺季附加费的配置
     */
    public function getBusySeasonPrice(): array
    {
        return [
            'large'       => 0,  //超大旺季附加费
            'long_weight' => 0, //超长超重旺季附加费
        ];
    }

    /**
     * @return array
     * 旺季住宅地址收费时间段
     */
    public function getResidentialExtraTime(): array
    {
        return [
            'start_at' => '2022-10-31',
            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
        ];
    }

    /**
     * @return array
     * 获取偏远地区附加费
     * remote_extra_price
     */
    public function getRemoteExtraPriceValue(): array
    {
        return [
            'default' => 1.75,
        ];
    }

    /**
     * 获取水印标签参数
     * label_watermark_params
     */
    public function getLabelWatermarkParams(): array
    {
        return [
            'g' => 'ne',
            'x' => '-5',
            'y' => '200'
        ];
    }
}
