<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\OutboundOrder;
use App\ShippingChannel;
use App\ShippingOrderInterface;

class PacSsChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'USER'; // 默认国家为美国
    public string $key = 'PAC_SS';
    public string $class = 'USER_DEFINED';
    protected string $name = 'PAC Special Service';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = '自选特殊渠道';
    protected string $english_name = 'PAC Special Service';
    protected string $api = 'void';

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        $attributes['domestic_channel'] = $this->isDomesticChannel();
        $attributes['international_channel'] = $this->isInternationalChannel();
        $attributes['label_watermark_params'] = $this->getLabelWatermarkParams();
        $attributes['busy_season_price'] = $this->getBusySeasonPrice();
        $attributes['residential_extra_time'] = $this->getResidentialExtraTime();
        $attributes['residential_extra_price'] = '0';
        $attributes['busy_season_time_slot'] = $this->getBusySeasonTimeSlot();
        $this->attributes = $attributes;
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
     * 是否是国内渠道
     * @return bool
     */
    public function isDomesticChannel(): bool
    {
        return true;
    }

    /**
     * 是否支持退件
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isSupportReturnOrder(): bool
    {
        return true;
    }

    /**
     * 费用项目是否为空
     * 默认 是，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isChargeEmpty(OutboundOrder $order): bool
    {
        if (!$order->getRawOriginal('price_table')) {
            return true;
        }

        return false;
    }

    /**
     * 是否允许执行扣费
     * 默认 是，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canExecCharge(OutboundOrder $order): bool
    {
        if (!$order->getRawOriginal('price_table')) {
            return false;
        }

        return true;
    }

    /**
     * 旺季附加费收费时间段
     * busy_season_time_slot
     */
    public function getBusySeasonTimeSlot(): array
    {
        return [
            'start_at' => date('Y') . '-01-01',
            'end_at' => date('Y') . '-12-31', // 截止日期是计算到了当天最后一毫秒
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
     * 是否用户自定义渠道
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isUserDefined(): bool
    {
        return true;
    }

    /**
     * 是否可以手动修改订单
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canEditOrderManually(): bool
    {
        return true;
    }

    /**
     * 是否可以和其他渠道一起分拣
     * 默认 可以，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canSortWithOhterChannel(): bool
    {
        return false;
    }

    /**
     * @return bool
     * 是否设置了区域表
     */
    public function isSetZoneTable(): bool
    {
        return false;
    }

    /**
     * @return bool
     * 是否设置了价格表
     */
    public function isSetPriceTable(): bool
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
            'g' => 'sw'
        ];
    }
}
