<?php

namespace App\Services\Business\ShippingChannels\ShippingNewChannels;

use App\ShippingNewChannel;

class UspsPmFrLbChannel extends ShippingNewChannel
{
    protected $attributes;
    protected string $name = 'United State Postal Service';
    protected string $chinese_name = '美国邮政PM大号盒子';
    protected string $english_name = 'USPS Priority Mail Flat Rate Large Box';
    protected string $api = 'endicia';
    protected string $price_table = 'usps_pm';
    protected string $zone_table = 'usps_zone';
    protected string $tracking_url = 'https://tools.usps.com/go/TrackConfirmAction?tLabels=';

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
     * 是否可以退回草稿
     * 默认 是，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canCancelConfirm(): bool
    {
        return false;
    }



    /**
     * @return float
     * 获取 price 仅 USPS_PM_FR_LB 支持
     */
    public function getPrice(): float
    {
        return 17.05;
    }

    /**
     * 获取水印标签参数
     * label_watermark_params
     */
    public function getLabelWatermarkParams(): array
    {
        return[
            'g' => 'ne',
            'x' => '-5',
            'y' => '140'
        ];
    }
}
