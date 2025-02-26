<?php

namespace App\Services\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;
use Illuminate\Support\Carbon;
use App\Traits\ShippingChannelComparator;

class ZipToExpChannel extends ShippingChannel
{
    use ShippingChannelComparator;

    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * 获取物流查询公司
     * 默认 null，子类可根据具体渠道需求重写
     * @return string|null
     */
    public function getTrackingQueryCompany(): ?string
    {
        return 'osm';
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
     * 是否 osm 渠道
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isOsmChannel(): bool
    {
        return true;
    }

    /**
     * 是否需要合规
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function needCompliance(): bool
    {
        return true;
    }

    /**
     * 获取附加费，渠道配置文件中的 extra_price_func 方法，迁移到此处执行
     * @param ShippingOrderInterface $order
     * @param bool $withOverResults
     * @return mixed
     */
    public function getExtraPrice(ShippingOrderInterface $order, $withOverResults = false)
    {
        $weight = !empty($order->getActualWeight()) ? $order->getActualWeight() : $order->itemsWeight();

        $length = $order->getLength();
        $width = $order->getWidth();
        $height = $order->getHeight();
        // 用于计算渠道额外的价格时需要使用到的额外条件
        $extraParams = [
            'totalVolume' => $order->totalVolume(),
        ];

        // TODO: 此处仅添加超大附加费逻辑，其他逻辑参考其他渠道，如遇修改，需检查其他逻辑是否符合（如所有附加费只取最大的）
        $OVER_LONG_PRICE = 0; // 超长附加费
        $OVER_WEIGHT_PRICE = 0; // 超重附加费
        $OVER_LARGE_PRICE = 0; // 超大件附加费

        $priceList = [
            'over_long_price' => 0,
            'over_weight_price' => 0,
            'over_large_price' => 0,
        ];

        $overlength = false;
        $overlengthWeight = 0;
        $overWeight = false;
        $calcWeight = max($weight, $overlengthWeight);
        $calcLength = $length + ($width + $height) * 2;

        // 所有产品体积*个数全加起来
        if (!isset($extraParams['totalVolume'])) {
            throw new \App\Exceptions\LogicException('缺少产品体积参数');
        }
        if ($extraParams['totalVolume'] > 6500) {
            $priceList['over_large_price'] = $OVER_LARGE_PRICE;
        }
        // 取得 $priceList 里的最大值，同时把不是最大值的置为 0
        $price = max($priceList);
        foreach ($priceList as $key => $value) {
            /** @phpstan-ignore-next-line */
            if ($value != $price) {
                $priceList[$key] = 0;
            }
        }

        if ($withOverResults) {
            return array_merge([
                "extra_price" => $price,
                "over_long" => $overlength,
                "over_long_weight" => $overlengthWeight,
                "over_weight" => $overWeight,
                "meta" => [
                    'weight' => $weight,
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
     * 获取偏远地区邮编表文件名
     * @return mixed
     */
    public function getRemoteExtraZoneTableName()
    {
        $date = Carbon::now();
        $month = $date->month;
        $day = $date->day;

        // 判断是否为闰年
        $isLeapYear = $date->isLeapYear();

        // 定义每个季度或周期的结束日期，基于月份区间
        $ranges = [
            ['start' => [1, 1],     'end' => [2, $isLeapYear ? 29 : 28], 'file' => 'osm_zone_1'], // 1月1日到2月28/29日
            ['start' => [3, 1],     'end' => [4, 30], 'file' => 'osm_zone_2'], // 3月1日到4月30日
            ['start' => [5, 1],     'end' => [6, 30], 'file' => 'osm_zone_3'], // 5月1日到6月30日
            ['start' => [7, 1],     'end' => [8, 31], 'file' => 'osm_zone_4'], // 7月1日到8月31日
            ['start' => [9, 1],     'end' => [10, 31], 'file' => 'osm_zone_5'], // 9月1日到10月31日
            ['start' => [11, 1],    'end' => [12, 31], 'file' => 'osm_zone_6'], // 11月1日到12月31日
        ];

        // 遍历日期范围，找到匹配的文件
        foreach ($ranges as $range) {
            // 获取开始和结束日期的月份和日期
            list($startMonth, $startDay) = $range['start'];
            list($endMonth, $endDay) = $range['end'];

            // 判断当前日期是否在此范围内
            if (($month == $startMonth && $day >= $startDay) || ($month == $endMonth && $day <= $endDay)) {
                return $range['file'];
            }
        }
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
}
