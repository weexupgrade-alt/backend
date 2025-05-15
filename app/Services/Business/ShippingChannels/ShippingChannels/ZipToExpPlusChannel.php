<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use App\Traits\ShippingChannelComparator;

class ZipToExpPlusChannel extends ShippingChannel
{
    use ShippingChannelComparator;

    protected $attributes;
    protected string $name = 'ZIPTO EXP PLUS';
    protected string $chinese_name = '至美通快速大包（EXP)';
    protected string $english_name = 'ZIPTO EXP PLUS';
    protected string $api = 'zipto_exp';
    protected string $price_table = 'zipto_exp_plus';
    protected string $zone_table = 'osm_zone';
    protected $tracking_url = 'http://osmart.osmworldwide.us/tracking/results?trackingNumbers=';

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
        $attributes['label_watermark_params'] = $this->getLabelWatermarkParams();
        $attributes['busy_season_price'] = $this->getBusySeasonPrice();
        $attributes['residential_extra_time'] = $this->getResidentialExtraTime();
        $attributes['residential_extra_price'] = '0';
        $attributes['busy_season_time_slot'] = $this->getBusySeasonTimeSlot();
        $attributes['volume_equation'] = $this->getVolumeEquation();
        $attributes['volume_limit'] = $this->getVolumeLimit();
        $attributes['dimension_limit_unit'] = $this->getDimensionLimitUnit();
        $attributes['tracking_url'] = $this->tracking_url;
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
            // 修改正则表达式匹配12位日期时间（YYMMDDHHMMSS格式）
            preg_match('/(\d{12})-(\d{12})/', $file, $matches);

            if ($matches) {
                $startDate = $matches[1];
                $endDate = $matches[2];

                // 构建完整日期时间格式（新增时分秒处理）
                // 需要支持2100年后时（比如2099年维护系统），替换'20'为'21'即可
                $startDateTimeStr = '20' . substr($startDate, 0, 2)   // 年
                    . '-' . substr($startDate, 2, 2)               // 月
                    . '-' . substr($startDate, 4, 2)               // 日
                    . ' ' . substr($startDate, 6, 2)               // 小时
                    . ':' . substr($startDate, 8, 2)               // 分钟
                    . ':' . substr($startDate, 10, 2);             // 秒


                $endDateTimeStr = '20' . substr($endDate, 0, 2)
                    . '-' . substr($endDate, 2, 2)
                    . '-' . substr($endDate, 4, 2)
                    . ' ' . substr($endDate, 6, 2)
                    . ':' . substr($endDate, 8, 2)
                    . ':' . substr($endDate, 10, 2);

                // 直接转换完整时间戳（不再硬编码时分秒）
                $startTimestamp = strtotime($startDateTimeStr);
                $endTimestamp = strtotime($endDateTimeStr);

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

        return $remoteExtraZoneTableName;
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
