<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;
use App\Traits\ShippingChannelComparator;

class UpsCadGrdChannel extends ShippingChannel
{
    use ShippingChannelComparator;

    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        $attributes['weight_limit_unit'] = $this->getWeightLimitUnit();
        $attributes['dimension_limit_unit'] = $this->getDimensionLimitUnit();
        $attributes['busy_season_time_slot'] = $this->getBusySeasonTimeSlot();
        $attributes['busy_season_price'] = $this->getBusySeasonPrice();
        $attributes['residential_extra_time'] = $this->getResidentialExtraTime();
        $attributes['residential_extra_price'] = $this->getResidentialExtraPrice();
        $attributes['remote_zone_table'] = $this->getremoteZoneTable();
        $attributes['remote_filter_method'] = $this->getremoteFilterMethod();
        $attributes['label_watermark_params'] = $this->getLabelWatermarkParams();
        $attributes['label_image_params'] = $this->getLabelImageParams();
        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    protected string $name = 'UPS Ground CAD';
    protected string $chinese_name = 'UPS 地面服务';
    protected string $english_name = 'UPS Ground CAD';
    protected string $api = 'ups_cad';
    protected string $price_table = 'ups_cad_ground';
    protected string $zone_table = 'ups_cad_ground';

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
     * 旺季住宅地址收费金额
     */
    public function getResidentialExtraPrice()
    {
        return 0;
    }

    /**
     * 获取附加费，渠道配置文件中的 extra_price_func 方法，迁移到此处执行
     * @param ShippingOrderInterface $order
     * @param bool $withOverResults
     * @return mixed
     */
    public function getExtraPrice(ShippingOrderInterface $order, $withOverResults = false)
    {
        $actualWeight = !empty($order->getActualWeight()) ? $order->getActualWeight() : $order->itemsWeight();

        $length = $order->getLength();
        $width = $order->getWidth();
        $height = $order->getHeight();

        $OVER_LONG_PRICE = 20; // 超长附加费
        $OVER_WEIGHT_PRICE = 22; // 超重附加费
        $OVER_LARGE_PRICE = 125; // 超大件附加费

        // 几个附加费，初始化为0
        $priceList = [
            'over_long_price' => 0,
            'over_weight_price' => 0,
            'over_large_price' => 0,
        ];

        $lengthArr = [$length, $width, $height];
        rsort($lengthArr);

        $calcLength = $length + ($width + $height) * 2;

        $overlength = $calcLength > 330 && $calcLength <= 419;
        $overlength2 = $calcLength >= 266 && $calcLength <= 330;

        // 90lb = 40500g
        $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 41000 : 0;

        $calcWeight = max($actualWeight, $overlengthWeight);
        // 50.71lb = 23000g
        $overWeight = $calcWeight > 23000;

        // 超长附加费
        if ($lengthArr[0] >= 121 || $lengthArr[1] > 76) {
            $priceList['over_long_price'] = $OVER_LONG_PRICE;
        }

        // 超重附加费
        if ($overWeight) {
            $priceList['over_weight_price'] = $OVER_WEIGHT_PRICE;
        }

        // 超大件附加费；
        if ($overlength || $lengthArr[0] > 243) {
            $priceList['over_large_price'] = $OVER_LARGE_PRICE;
        }

        // 取得 $priceList 里的最大值，同时把不是最大值的置为 0
        $price = max($priceList);
        foreach ($priceList as $key => $value) {
            if ($value != $price) {
                $priceList[$key] = 0;
            }
        }

        if ($withOverResults) {
            return array_merge([
                "extra_price" => $price,
                "over_long_weight" => $overlengthWeight,
                "over_long" => ($overlength || $lengthArr[0] > 121 || $lengthArr[1] > 76),
                "over_weight" => $overWeight,
                "meta" => [
                    'weight' => $actualWeight,
                    'calc_weight' => $calcWeight,
                    'length' => $length,
                    'width' => $width,
                    'height' => $height,
                    'calc_length' => $calcLength,
                ],
            ], $priceList);
        }

        return $price;
    }

    /**
     * @return string
     * 获取偏远区表名
     */
    public function getRemoteZoneTable(): string
    {
        return 'ups_cad_ground';
    }

    /**
     * 获取偏远分区筛选条件
     */
    public function getRemoteFilterMethod(): string
    {
        return 'interval';
    }

    /**
     * @return array
     * 获取标签图片参数
     * label_image_params
     */
    public function getLabelImageParams(): array
    {
        return [
            'rotate' => '90'
        ];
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
