<?php

namespace App\Services\ShippingNewChannels;

use App\ShippingNewChannel;
use App\ShippingOrderInterface;
use Illuminate\Support\Carbon;

class ZipToExpChannel extends ShippingNewChannel
{
    protected $attributes;
    protected string $name = 'ZIPTO EXP';
    protected string $chinese_name = '至美通快速小包（EXP)';
    protected string $english_name = 'ZIPTO EXP';
    protected string $api = 'zipto_exp';
    protected string $price_table = 'zipto_exp';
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
     *  获取体积参数
     *  默认 获取文件数据，子类可根据具体渠道需求重写
     * vol_weight_parameter
     */
    public function getVolWeightParameter(): int
    {
        return 6000;
    }

    /**
     * @return bool
     * 是否使用偏远分区
     * 默认 否，子类可根据具体渠道需求重写
     */
    public function isUseRemoteZone(): bool
    {
        return true;
    }

    /**
     * 获取偏远地区附加费表
     * remote_extra_table
     */
    public function getRemoteExtraTable(): string
    {
        return 'osm_zone';
    }

    /**
     * @return bool
     * 是否使用仓库分区
     * 默认 否，子类可根据具体渠道需求重写
     */
    public function isUseWarehouseZone(): bool
    {
        return true;
    }

    /**
     * @return string
     * 渠道重量限制
     * weight_limit
     */
    public function getWeightLimit(): string
    {
        return '0-450)';
    }

    /**
     * @return string
     * 渠道第一边限制
     * longest_side
     */
    public function getLongestSide(): string
    {
        return '0-54)';
    }

    /**
     * @return string
     * 渠道第二边限制
     * second_long_side
     */
    public function getSecondLongSide(): string
    {
        return '0-42)';
    }

    /**
     * @return string
     * 渠道第三边限制
     * third_long_side
     */
    public function getThirdLongSide(): string
    {
        return '0-35)';
    }

    /**
     * @return array
     * 获取偏远附加费
     * remote_extra_price
     */
    public function getRemoteExtraPriceValue(): array
    {
        return [
            'default' => 1.25,
        ];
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
