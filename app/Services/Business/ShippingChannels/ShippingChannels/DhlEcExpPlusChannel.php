<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;

class DhlEcExpPlusChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'DHL_EC_EXP_PLUS';
    public string $class = 'US_DHL';// 渠道分类
    protected string $name = 'DHL EC EXP PLUS';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = 'DHL快速大包（EXP)';
    protected string $english_name = 'DHL EC EXP PLUS';
    protected string $api = 'dhl';
    protected $tracking_url = 'https://webtrack.dhlglobalmail.com/?trackingnumber=';
    protected string $zone_table = 'dhl_ec_zone';
    protected string $price_table = 'dhl_ec_exp_plus';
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
            'start_at' => '2025-10-01',
            'end_at'   => '2026-02-16', // 截止日期是计算到了当天最后一毫秒
        ];
    }

    /**
     * @return array
     * 旺季附加费的配置
     */
    public function getBusySeasonPrice(): array
    {
        return [
            'calculate_type' => 'weight_stage',
            'stages' => [
                '1-8' => [
                    '0-1350)' => 0.62,
                    '1350-4500)' => 0.77,
                    '4500-11250)' => 1.07
                ],
                'remote' => [
                    '0-1350)' => 0.67,
                    '1350-4500)' => 1.07,
                    '4500-11250)' => 1.57
                ]
            ]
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
}
