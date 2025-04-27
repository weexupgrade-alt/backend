<?php

namespace App\Services\Business\ShippingChannels\ShippingNewChannels;

use App\OutboundOrder;
use App\ShippingNewChannel;

class ZipToUspsChannel extends ShippingNewChannel
{
    protected $attributes;
    protected string $name = 'ZIPTO USPS';
    protected string $chinese_name = '至美通邮政专线';
    protected string $english_name = 'ZIPTO Post Special Service';
    protected string $api = 'kcl_usps';
    protected string $price_table = 'zipto_usps';
    protected string $zone_table = 'usps_zone';

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        $attributes['weight_limit_unit'] = $this->getWeightLimitUnit();
        $attributes['busy_season_time_slot'] = $this->getBusySeasonTimeSlot();
        $attributes['busy_season_price'] = $this->getBusySeasonPrice();
        $attributes['residential_extra_time'] = $this->getResidentialExtraTime();
        $attributes['residential_extra_price'] = '0';
        $attributes['label_watermark_params'] = $this->getLabelWatermarkParams();
        $attributes['dimension_limit_unit'] = $this->getDimensionLimitUnit();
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
     * 计算扫描「实际」重量
     * 取最大重量为扫描重量
     * @param OutboundOrder $order
     * @param $actualWeight
     * @return mixed
     */
    public function calcActualWeight(OutboundOrder $order, $actualWeight): mixed
    {
        if ($order->weight) {
            $actualWeight = max($actualWeight, $order->weight);
        }

        return $actualWeight;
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
            'y' => '130'
        ];
    }
}
