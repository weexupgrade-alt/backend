<?php

namespace App\Services\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;
use Illuminate\Support\Carbon;

class ZipToExpChannel extends ShippingChannel
{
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
            /** @psalm-suppress TypeDoesNotContainType */
            if ($value != $price) { /** @phpstan-ignore-line */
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
        // 默认取配置文件中的分区表
        $remoteExtraZoneTableName = parent::getRemoteExtraZoneTableName();

        $date = Carbon::now();
        $month = $date->month;
        $year = $date->format('y');
        $month = $date->month;
        $day = $date->day;
        $filePrefix = 'osm_zone_' . $year;

        // 判断是否为闰年
        $isLeapYear = $date->isLeapYear();

        // 定义每个季度或周期的结束日期，基于月份区间
        $ranges = [
            [
                'start' => [1, 1],
                'end' => [2, $isLeapYear ? 29 : 28],
                'file' => "{$filePrefix}0101-{$year}0229"
            ], // 1月1日到2月28/29日
            [
                'start' => [3, 1],
                'end' => [4, 30],
                'file' => "{$filePrefix}0301-{$year}0430"
            ], // 3月1日到4月30日
            [
                'start' => [5, 1],
                'end' => [6, 30],
                'file' => "{$filePrefix}0501-{$year}0630"
            ], // 5月1日到6月30日
            [
                'start' => [7, 1],
                'end' => [8, 31],
                'file' => "{$filePrefix}0701-{$year}0831"
            ], // 7月1日到8月31日
            [
                'start' => [9, 1],
                'end' => [10, 31],
                'file' => "{$filePrefix}0901-{$year}1031"
            ], // 9月1日到10月31日
            [
                'start' => [11, 1],
                'end' => [12, 31],
                'file' => "{$filePrefix}1101-{$year}1231"
            ], // 11月1日到12月31日
        ];

        // 遍历日期范围，找到匹配的文件
        $rangesExistFiles = [];
        foreach ($ranges as $range) {
            // 获取开始和结束日期的月份和日期
            list($startMonth, $startDay) = $range['start'];
            list($endMonth, $endDay) = $range['end'];

            // 文件是否存在
            if ($rangeExistFile = file_exists(config_path("shipping/zone_tables/remote_extra/{$range['file']}.csv"))) {
                $rangesExistFiles[] = $range['file'];
                $remoteExtraZoneTableName = $range['file'];
            }

            // 判断当前日期是否在此范围内
            if (($month == $startMonth && $day >= $startDay) || ($month == $endMonth && $day <= $endDay)) {
                // 如果文件不存在，取上一个文件
                if (!$rangeExistFile && !empty($rangesExistFiles)) {
                    $remoteExtraZoneTableName = end($rangesExistFiles);
                }

                break;
            }
        }

        return $remoteExtraZoneTableName;
    }
}
