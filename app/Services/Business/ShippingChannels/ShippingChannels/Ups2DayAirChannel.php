<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;

class Ups2DayAirChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'UPS_2_DAY_AIR';
    public string $class = 'US_UPS';
    protected string $name = 'UPS 2 DAY AIR';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = 'UPS 两日达服务';
    protected string $english_name = 'UPS 2 DAY AIR';
    protected string $api = 'ups';
    protected string $price_table = 'ups_2nd';
    protected string $zone_table = 'ups_ground';
    protected $tracking_url = 'https://wwwapps.ups.com/tracking/tracking.cgi?tracknum=';
    protected $OVER_LONG_PRICE = 18; // 超长附加费
    protected $OVER_WEIGHT_PRICE = 22.5; // 超重附加费
    protected $OVER_LARGE_PRICE = 95; // 超大件附加费
    protected $OVER_LARGE_WEIGHT = 40500;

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


        $attributes['busy_season_time_slot'] = $this->getBusySeasonTimeSlot();
        $attributes['busy_season_price'] = $this->getBusySeasonPrice();
        $attributes['residential_extra_time'] = $this->getResidentialExtraTime();
        $attributes['residential_extra_price'] = $this->getResidentialExtraPrice();
        $attributes['label_watermark_params'] = $this->getLabelWatermarkParams();
        $attributes['label_image_params'] = $this->getLabelImageParams();
        $attributes['tracking_url'] = $this->tracking_url;
        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * 获取住宅地址旺季附加费收费金额
     * residential_extra_price
     */
    public function getResidentialExtraPrice(): float
    {
        return 2.2;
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
        $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 40500 : 0;

        $calcWeight = max($actualWeight, $overlengthWeight);
        // 50lb = 22500g
        $overWeight = $calcWeight > 22500;

        // 超长附加费
        if (($lengthArr[0] >= 121 && $lengthArr[0] <= 243) || $lengthArr[1] > 76 || $overlength2) {
            $priceList['over_long_price'] = $this->OVER_LONG_PRICE;
        }

        // 超重附加费
        if ($overWeight) {
            $priceList['over_weight_price'] = $this->OVER_WEIGHT_PRICE;
        }

        // 超大件附加费；
        if ($overlength || $lengthArr[0] > 243) {
            $priceList['over_large_price'] = $this->OVER_LARGE_PRICE;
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
                "over_long" => ($overlength || $overlength2 || $lengthArr[0] > 121 || $lengthArr[1] > 76),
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
     * @return array
     * 旺季时间段
     */
    public function getBusySeasonTimeSlot(): array
    {
        return [
            'start_at' => '2024-01-01',
            'end_at'   => '2024-01-13', // 截止日期是计算到了当天最后一毫秒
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
     * 将超长、超重、超大附加费的数据以 Array 格式返回
     * @return array
     */
    public function getOverExtraPriceJson()
    {
        return [
            'over_long_price'   => $this->OVER_LONG_PRICE,
            'over_weight_price' => $this->OVER_WEIGHT_PRICE,
            'over_large_price'  => $this->OVER_LARGE_PRICE,
            'over_long_rule'    => ['or' => [['and' => ['Length >= 121','Length <= 243']], 'Width > 76',['and' => ['Length+(Width+Height)*2 >= 266','Length+(Width+Height)*2 <= 330']]]],
            'over_weight_rule'  => ['or' => ['Length > 243', 'Weight > 22500',['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
            'over_large_rule'   => ['or' => ['Length > 243', ['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
            'over_large_weight' => $this->OVER_LARGE_WEIGHT,
        ];
    }
}
