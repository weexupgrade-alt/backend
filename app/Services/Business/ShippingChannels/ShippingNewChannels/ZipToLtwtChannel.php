<?php

namespace App\Services\Business\ShippingChannels\ShippingNewChannels;

use App\ShippingNewChannel;

class ZipToLtwtChannel extends ShippingNewChannel
{
    protected $attributes;
    protected string $name = 'ZIPTO Lightweight Parcel';
    protected string $chinese_name = '至美通自营虚拟仓小包';
    protected string $english_name = 'ZIPTO Lightweight Parcel';
    protected string $api = 'osm';
    protected string $price_table = 'zipto_ltwt';
    protected string $zone_table = 'osm_zone';
    protected string $tracking_url = 'http://osmart.osmworldwide.us/tracking/results?trackingNumbers=';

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
        $attributes['label_watermark_params'] = $this->getLabelWatermarkParams();
        $attributes['busy_season_price'] = $this->getBusySeasonPrice();
        $attributes['residential_extra_time'] = $this->getResidentialExtraTime();
        $attributes['residential_extra_price'] = '0';
        $attributes['busy_season_time_slot'] = $this->getBusySeasonTimeSlot();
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
     * 是否可以转换渠道
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canTransformPackage(): bool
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
            'g' => 'ne',
            'x' => '-5',
            'y' => '170'
        ];
    }
}
