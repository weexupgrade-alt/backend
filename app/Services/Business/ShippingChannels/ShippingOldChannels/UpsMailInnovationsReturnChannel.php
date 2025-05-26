<?php

namespace App\Services\Business\ShippingChannels\ShippingOldChannels;

use App\ShippingOldChannel;
use App\ShippingOrderInterface;

class UpsMailInnovationsReturnChannel extends ShippingOldChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * 获取住宅地址旺季附加费收费金额
     * @return mixed
     */
    public function getResidentialExtraPrice()
    {
        return $this->getAttribute('residential_extra_price');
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

        $priceList = [
            'over_long_price' => 0,
            'over_weight_price' => 0,
            'over_large_price' => 0,
        ];

        if ($length >= 50 || $width >= 50 || $height >= 50) {
            $priceList['over_long_price'] = 5;
        }

        if ($length >= 70 || $width >= 70 || $height >= 70) {
            $priceList['over_long_price'] = 15;
        }

        $price = max($priceList);

        //都是超长附加费
        if ($withOverResults) {
            return array_merge([
                "extra_price" => $price,
                "over_long" => $price > 0, /** @phpstan-ignore-line */
                "meta" => [
                    'weight' => $actualWeight,
                    'length' => $length,
                    'width' => $width,
                    'height' => $height,
                ],
            ], $priceList);
        }

        return $price;
    }
}
