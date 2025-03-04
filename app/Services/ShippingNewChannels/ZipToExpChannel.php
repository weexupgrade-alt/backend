<?php

namespace App\Services\ShippingNewChannels;

use App\ShippingNewChannel;
use App\ShippingOrderInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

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

//    /**
//     *  获取体积参数
//     *  默认 获取文件数据，子类可根据具体渠道需求重写
//     * vol_weight_parameter
//     */
//    public function getVolWeightParameter(): int
//    {
//        return 6000;
//    }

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
