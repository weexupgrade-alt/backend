<?php

namespace App\Services\Business\ShippingChannels\ShippingOldChannels;

use App\ShippingOldChannel;
use App\ShippingOrderInterface;

class PostCadChannel extends ShippingOldChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

        // 将配置应用到渠道
        $this->attributes = $attributes;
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
}
