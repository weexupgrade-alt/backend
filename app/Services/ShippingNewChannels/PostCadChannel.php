<?php

namespace App\Services\ShippingNewChannels;

use App\ShippingNewChannel;
use App\ShippingOrderInterface;

class PostCadChannel extends ShippingNewChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    protected string $name = 'POST CAD';
    protected string $chinese_name = 'POST CAD 地面服务';
    protected string $english_name = 'POST CAD Ground';
    protected string $api = 'post_cad';
    protected string $zone_table = 'post_cad_ground';
    protected string $price_table = 'post_cad_ground';

    /**
     * @return array
     * API 参数
     */
    public function getApiParams(): array
    {
        return [
            'Service' => [
                'Code' => '03',
                'ReturnLabelType' => 'RETURN_ORDER',
            ],
            'sigconPrice' => 3.5,
        ];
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

        $OVER_LONG_PRICE = 28; // 超长附加费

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
        // 90lb = 40500g; note: 当前渠道应该只收取超长附加费，如果后续确定不收取超重附加费，需要去掉相关计算逻辑
        $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 40500 : 0;

        $calcWeight = max($actualWeight, $overlengthWeight);
        // 50lb = 22500g； note: 当前渠道应该只收取超长附加费，如果后续确定不收取超重附加费，需要去掉相关计算逻辑
        $overWeight = $calcWeight > 22500;

        // 超长附加费
        if ($lengthArr[0] > 100 || $lengthArr[1] > 100 || $lengthArr[2] > 100) {
            $priceList['over_long_price'] = $OVER_LONG_PRICE;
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
                "over_long" => ($lengthArr[0] > 100 || $lengthArr[1] > 100 || $lengthArr[2] > 100),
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
     * 是否是国内渠道
     * @return bool
     */
    public function isDomesticChannel(): bool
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
     * @return bool
     * 是否使用仓库分区
     */
    public function isUseWarehouseZone(): bool
    {
        return true;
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
     * @return string
     * 获取渠道的尺寸方程
     * 长+2(宽+高)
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
        return 'ups_zone';
    }

    /**
     * 获取体积参数
     * 默认 获取文件数据，子类可根据具体渠道需求重写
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
        return '<200';
    }

    /**
     * 获取渠道的尺寸限制
     * @return string
     * dimension_limit
     */
    public function getDimensionLimit(): string
    {
        return '<300';
    }

    /**
     * @return string
     * 渠道重量限制
     * weight_limit
     */
    public function getWeightLimit(): string
    {
        return '0-30000)';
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
            'y' => '165'
        ];
    }
}
