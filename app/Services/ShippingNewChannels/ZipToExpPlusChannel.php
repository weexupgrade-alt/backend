<?php

namespace App\Services\ShippingNewChannels;

use App\ShippingNewChannel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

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
        $remoteExtraZoneTableName = null;

        // 获取当前日期的时间戳
        $currentTimestamp = Carbon::now()->timestamp;

        // 获取指定目录下的所有文件
        $files = File::allFiles(config_path('shipping/zone_tables/remote_extra'));

        // 过滤出以 "osm_zone_" 为前缀的文件
        $osmZoneFiles = collect($files)->filter(function ($file) {
            return strpos($file->getFilename(), 'osm_zone_') === 0;
        })->map(function ($file) {
            return str_replace('.csv', '', $file->getFilename());
        })->all();

        $osmZoneFiles = array_values($osmZoneFiles); // 重置数组索引
        sort($osmZoneFiles); // 按文件名升序排序

        // 遍历文件，匹配日期区间
        foreach ($osmZoneFiles as $file) {
            // 从文件名中提取日期区间
            preg_match('/(\d{6})-(\d{6})/', $file, $matches);

            if ($matches) {
                $startDate = $matches[1];
                $endDate = $matches[2];

                // 将文件中的日期区间转为时间戳，开始时间为 00:00:00，结束时间为 23:59:59
                $startTimestamp = strtotime('20' . substr($startDate, 0, 2) . '-' . substr($startDate, 2, 2) . '-' . substr($startDate, 4, 2) . ' 00:00:00');
                $endTimestamp = strtotime('20' . substr($endDate, 0, 2) . '-' . substr($endDate, 2, 2) . '-' . substr($endDate, 4, 2) . ' 23:59:59');

                // 检查当前日期是否在区间内
                if ($currentTimestamp >= $startTimestamp && $currentTimestamp <= $endTimestamp) {
                    $remoteExtraZoneTableName = $file;
                    break;
                }
            }
        }

        // 未匹配到当前日期的分区表，取最后一个分区表
        if (empty($remoteExtraZoneTableName) && !empty($osmZoneFiles)) {
            $remoteExtraZoneTableName = end($osmZoneFiles);
        }

        // 还取不到的话，取渠道配置中的分区表
        if (empty($remoteExtraZoneTableName)) {
            $remoteExtraZoneTableName = parent::getRemoteExtraZoneTableName();
        }

        // 如果分区表取到了 osm_zone_250307-250430 且当前日期是 2025-03-07 20:00:00 之前，使用 osm_zone_250101-250306 分区表
        if ($remoteExtraZoneTableName == 'osm_zone_250307-250430' && $currentTimestamp < strtotime('2025-03-07 20:00:00')) {
            $remoteExtraZoneTableName = 'osm_zone_250101-250306';
        }

        return $remoteExtraZoneTableName;
    }
}
