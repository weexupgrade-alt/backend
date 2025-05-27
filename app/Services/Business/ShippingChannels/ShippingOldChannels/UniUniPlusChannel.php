<?php

namespace App\Services\Business\ShippingChannels\ShippingOldChannels;

use App\ShippingOldChannel;
use App\ShippingOrderInterface;
use App\Traits\ShippingChannelComparator;

class UniUniPlusChannel extends ShippingOldChannel
{
    use ShippingChannelComparator;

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

        $OVER_LONG_PRICE = 15; // 超长附加费
        $OVER_LARGE_PRICE = 30; // 超大件附加费

        // 几个附加费，初始化为0
        $priceList = [
            'over_long_price' => 0,
            'over_weight_price' => 0,
            'over_large_price' => 0,
        ];

        $lengthArr = [$length, $width, $height];
        rsort($lengthArr);

        $calcLength = $length * $width * $height;

        $overlength = $calcLength > 27000;

        // 超长附加费
        if ($lengthArr[0] > 50) {
            $priceList['over_long_price'] = $OVER_LONG_PRICE;
        }
        // 超大件附加费；
        if ($overlength) {
            $priceList['over_large_price'] = $OVER_LARGE_PRICE;
        }


        // 附加费叠加收取
        $price = array_sum($priceList);

        if ($withOverResults) {
            return array_merge([
                "extra_price" => $price,
                "over_long" => ($lengthArr[0] > 50),
                "meta" => [
                    'weight' => $actualWeight,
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
