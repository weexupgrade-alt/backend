<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;

class UspsPmChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'USPS_PM';
    public string $class = 'US_USPS';
    protected string $name = 'USPS Priority Mail';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = '美国邮政大包';
    protected string $english_name = 'USPS Priority Mail';
    protected string $api = 'kcl_usps';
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
     * 获取物流查询公司
     * 默认 null，子类可根据具体渠道需求重写
     * @return string|null
     */
    public function getTrackingQueryCompany(): ?string
    {
        return 'shippingapis';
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
