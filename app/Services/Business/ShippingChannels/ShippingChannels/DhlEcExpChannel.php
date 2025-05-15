<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;
use App\Traits\ShippingChannelComparator;

class DhlEcExpChannel extends ShippingChannel
{
    use ShippingChannelComparator;

    protected $attributes;
    protected string $name = 'DHL EC EXP';
    protected string $chinese_name = 'DHL快速小包（EXP)';
    protected string $english_name = 'DHL EC EXP';
    protected string $api = 'dhl';
    protected $tracking_url = 'https://webtrack.dhlglobalmail.com/?trackingnumber=';
    protected string $zone_table = 'dhl_ec_zone';
    protected string $price_table = 'dhl_ec_exp';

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
     * 获取物流查询公司
     * 默认 null，子类可根据具体渠道需求重写
     * @return string|null
     */
    public function getTrackingQueryCompany(): ?string
    {
        return 'dhl';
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
            'y' => '120'
        ];
    }

    /**
     * 获取体积限制
     * 默认 null，子类可根据具体渠道需求重写
     */
    public function getVolumeLimit(): string
    {
        return '<55000';
    }


    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getMaxInWeightAndVolumeWeight($weight, $length, $width, $height): float
    {
        // 手动调用父类方法并执行拦截器逻辑
        return $this->__call('getMaxInWeightAndVolumeWeight', [$weight, $length, $width, $height]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getZoneShippingPrice($zone, $weight)
    {
        return $this->__call('getZoneShippingPrice', [$zone, $weight]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getExtraPriceWithRemote($order)
    {
        return $this->__call('getExtraPriceWithRemote', [$order]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getProvinceExtraPrice(ShippingOrderInterface $order)
    {
        return $this->__call('getProvinceExtraPrice', [$order]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getRemoteExtraPrice(ShippingOrderInterface $order)
    {
        return $this->__call('getRemoteExtraPrice', [$order]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getShippingPrice(ShippingOrderInterface $order)
    {
        return $this->__call('getShippingPrice', [$order]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getWarehouseId($postalCode, $countryCode)
    {
        return $this->__call('getWarehouseId', [$postalCode, $countryCode]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getShippingZoneFromOrder(ShippingOrderInterface $order)
    {
        return $this->__call('getShippingZoneFromOrder', [$order]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function shippingWeight(ShippingOrderInterface $order, $unit = 'lb')
    {
        return $this->__call('shippingWeight', [$order, $unit]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function overLongWeight(ShippingOrderInterface $order, $unit = 'lb')
    {
        return $this->__call('overLongWeight', [$order, $unit]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function orderWeight(ShippingOrderInterface $order, $unit = 'lb')
    {
        return $this->__call('orderWeight', [$order, $unit]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function volumeWeight(ShippingOrderInterface $order, $unit = 'lb')
    {
        return $this->__call('volumeWeight', [$order, $unit]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getNoZoneShippingPrice($weight, $tableType = 'price_table')
    {
        return $this->__call('getNoZoneShippingPrice', [$weight, $tableType]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getRemoteExtraZoneOfPostalCode($shipToPostalCode)
    {
        return $this->__call('getRemoteExtraZoneOfPostalCode', [$shipToPostalCode]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getZoneOfPostalCode($shipToPostalCode, $warehouseId = null)
    {
        return $this->__call('getZoneOfPostalCode', [$shipToPostalCode, $warehouseId]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getZoneOfCountryCode($queryCountryCode, $warehouseId = null)
    {
        return $this->__call('getZoneOfCountryCode', [$queryCountryCode, $warehouseId]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getRemoteExtraZoneTable()
    {
        return $this->__call('getRemoteExtraZoneTable', []);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getZoneTable($warehouseId = null)
    {
        return $this->__call('getZoneTable', [$warehouseId]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getPriceTable($tableType = 'price_table')
    {
        return $this->__call('getPriceTable', [$tableType]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getApiClassInstance(ShippingOrderInterface $order)
    {
        return $this->__call('getApiClassInstance', [$order]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getVolumeWeight($length, $width, $height)
    {
        return $this->__call('getVolumeWeight', [$length, $width, $height]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function getShippingZone($postalCode, $countryCode, $warehouseId)
    {
        return $this->__call('getShippingZone', [$postalCode, $countryCode, $warehouseId]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function isRemoteZone($customPostalCode)
    {
        return $this->__call('isRemoteZone', [$customPostalCode]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function dimensionAvailable($length, $width, $height)
    {
        return $this->__call('dimensionAvailable', [$length, $width, $height]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function volumeAvailable($length, $width, $height)
    {
        return $this->__call('volumeAvailable', [$length, $width, $height]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function longestSideAvailable($length, $width, $height, $position = 0)
    {
        return $this->__call('longestSideAvailable', [$length, $width, $height, $position]);
    }

    /**
     * __call专用 用于并行策略 后期会删除 20250226 gzy
     */
    public function available($weight, $length, $width, $height)
    {
        return $this->__call('available', [$weight, $length, $width, $height]);
    }
}
