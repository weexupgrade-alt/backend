<?php

namespace App\Services\Business\ShippingChannels\ShippingNewChannels;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ShippingNewChannel;
use App\ShippingOrderInterface;

class UniUniPlusChannel extends ShippingNewChannel
{
    protected $attributes;
    protected string $name = 'UNIUNI PLUS';
    protected string $chinese_name = 'UNIUNI大包';
    protected string $english_name = 'UNIUNI PLUS';
    protected string $api = 'uniuni';
    protected string $price_table = 'uniuni_plus';
    protected string $zone_table = 'uniuni_zone';

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        $attributes['domestic_channel'] = $this->isDomesticChannel();
        $attributes['weight_limit_unit'] = $this->getWeightLimitUnit();
        $attributes['label_watermark_params'] = $this->getLabelWatermarkParams();
        $attributes['volume_limit'] = $this->getVolumeLimit();
        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * 获取水印标签参数
     * label_watermark_params
     */
    public function getLabelWatermarkParams(): array
    {
        return[
            'g' => 'sw',
            'x' => '5',
            'y' => '25'
        ];
    }

    /**
     * 是否是国内渠道
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isDomesticChannel(): bool
    {
        return true;
    }

    public function getVolumeLimit()
    {
        return '<27000';
    }
}
