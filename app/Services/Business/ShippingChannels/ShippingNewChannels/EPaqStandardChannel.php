<?php

namespace App\Services\Business\ShippingChannels\ShippingNewChannels;

use App\ShippingNewChannel;

class EPaqStandardChannel extends ShippingNewChannel
{
    protected $attributes;
    protected string $name = 'E-PAQ-STANDARD';
    protected string $chinese_name = 'E-PAQ-STANDARD';
    protected string $english_name = 'E-PAQ-STANDARD';
    protected string $api = 'asendia';
    protected string $zone_table = 'asendia_e_paq_zone';
    protected string $price_table = 'asendia_e_paq_standard';
    protected string $tracking_url = 'https://a1.asendiausa.com/tracking/?trackingnumber=';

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
        $attributes['international_channel'] = $this->isInternationalChannel();
        $attributes['dimension_limit_unit'] = $this->getDimensionLimitUnit();
        $attributes['tracking_url'] = $this->tracking_url;
        // 将配置应用到渠道
        $this->attributes = $attributes;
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
     * 是否是国际渠道
     * @return bool
     */
    public function isInternationalChannel(): bool
    {
        return true;
    }

    /**
     * 获取水印标签参数
     * label_watermark_params
     */
    public function getLabelWatermarkParams(): array
    {
        return [
            'fontsize' => 700,
            'g'        => 'ne',
            'x'        => '-5',
            'y'        => '260'
        ];
    }
}
