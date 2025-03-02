<?php

namespace App\Services\ShippingNewChannels;

use App\ShippingNewChannel;
use Illuminate\Support\Carbon;

class ZipToExpPlusChannel extends ShippingNewChannel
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
}
