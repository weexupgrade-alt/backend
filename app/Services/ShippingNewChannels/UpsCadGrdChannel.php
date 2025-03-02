<?php

namespace App\Services\ShippingNewChannels;

use App\ShippingNewChannel;
use App\ShippingOrderInterface;

class UpsCadGrdChannel extends ShippingNewChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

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
     * API 参数
     */
    public function getApiParams(): array
    {
        return [
            'Service' => [
                'Code' => '11',
                'ReturnLabelType' => 'RETURN_ORDER',
            ],
            'sigconPrice' => 5,
        ];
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
     * @return bool
     * 是否使用仓库分区
     */
    public function isUseWarehouseZone(): bool
    {
        return true;
    }

    /**
     * @return bool
     * 是否使用偏远分区
     */
    public function isUseRemoteZone(): bool
    {
        return true;
    }

    /**
     * @param $customPostalCode
     * @return bool
     * 是否是偏远区
     */
    public function isRemoteZone($customPostalCode): bool
    {
        $codeList = config('shipping.remote_area_zone');
        $remoteKey = $this->getRemoteZoneTable();

        if (
            in_array(substr($customPostalCode, 0, 5), $codeList[$remoteKey])
            || in_array(substr($customPostalCode, 0, 3), $codeList[$remoteKey])
        ) {
            return true;
        }

        return false;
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
     * 是否支持出库
     * 默认 否，子类可根据具体渠道需求重写
     */
    public function isOutboundChannel(): bool
    {
        return true;
    }

    /**
     * 是否支持退件
     * 默认 否，子类可根据具体渠道需求重写
     */
    public function isReturnChannel(): bool
    {
        return true;
    }

    /**
     * 获取渠道的尺寸方程
     */
    public function getDimensionEquation(): string
    {
        return 'L+2(W+H)';
    }

    /**
     * 获取偏远地区附加费表
     * remote_extra_table
     * 默认 不支持null，子类可根据具体渠道需求重写
     */
    public function getRemoteExtraTable(): string
    {
        return 'ups_cad_zone';
    }

    /**
     * 获取体积参数
     * 默认 获取文件数据，子类可根据具体渠道需求重写
     * vol_weight_parameter
     */
    public function getVolWeightParameter(): int
    {
        return 5000;
    }

    /**
     * @return string
     * 渠道长度限制
     * length_limit
     */
    public function getLengthLimit(): string
    {
        return '<274';
    }

    /**
     * 获取渠道的尺寸限制
     * @return string
     * dimension_limit
     */
    public function getDimensionLimit(): string
    {
        return '<419';
    }

    /**
     * @return string
     * 渠道重量限制
     * weight_limit
     */
    public function getWeightLimit(): string
    {
        return '0-67500)';
    }

    /**
     * @return array
     * 获取偏远附加费
     * remote_extra_price
     */
    public function getRemoteExtraPriceValue(): array
    {
        return [
            'zonea' => 4,
            'zoneb' => 4,
            'zonec' => 16,
            'zoned' => 40,
        ];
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
}
