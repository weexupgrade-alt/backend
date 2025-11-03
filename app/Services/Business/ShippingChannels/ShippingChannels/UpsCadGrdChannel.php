<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;

class UpsCadGrdChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'CA';
    public string $key = 'UPS_CAD_GRD';
    public string $class = 'CA_UPS';
    protected $OVER_LONG_PRICE = 20; // 超长附加费
    protected $OVER_WEIGHT_PRICE = 22; // 超重附加费
    protected $OVER_LARGE_PRICE = 125; // 超大件附加费
    protected $OVER_LARGE_WEIGHT = 41000;

    public function applyConfig(array $attributes): void
    {
        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    protected string $name = 'UPS Ground CAD';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = 'UPS 地面服务';
    protected string $english_name = 'UPS Ground CAD';
    protected string $api = 'ups_cad';
    protected string $price_table = 'ups_cad_ground';
    protected string $zone_table = 'ups_cad_ground';

    /**
     * 旺季住宅地址收费金额
     */
    public function getResidentialExtraPrice(): float
    {
        return $this->attributes['residential_extra_price'];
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
        $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? $this->OVER_LARGE_WEIGHT : 0;

        $calcWeight = max($actualWeight, $overlengthWeight);
        // 50.71lb = 23000g
        $overWeight = $calcWeight > 23000;

        // 超长附加费
        if ($lengthArr[0] >= 121 || $lengthArr[1] > 76) {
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
}
