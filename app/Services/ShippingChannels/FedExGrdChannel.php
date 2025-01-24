<?php

namespace App\Services\ShippingChannels;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\ShippingChannel;
use App\ShippingOrderInterface;

class FedExGrdChannel extends ShippingChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * 验证第三方账号
     * @return true|null
     */
    public function validateThirdPartyAccount(OutboundOrder|BulkOutboundOrder $order): bool|null
    {
        if ($order->order_type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
            if (!$order->bill_third_party_account || !$order->bill_third_party_postal_code) {
                throw new LogicException('bill third party account required.');
            }
            return true;
        }

        return null;
    }

    /**
     * 是否允许修改地址
     * 默认允许，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canChangeAddress(OutboundOrderDelivery $delivery): bool
    {
        foreach ($delivery->boxes as $box) {
            if ($box->label_image_url) {
                return false;
            }
        }

        return true;
    }

    /**
     * 是否自动获取 label
     * 默认否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isAutoGetLable(): bool
    {
        return true;
    }

    /**
     * 获取 label image 时是否裁剪图片
     * 默认否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isResizeWhenGetLabelImage(): bool
    {
        return true;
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
        $weight = !empty($order->getActualWeight()) ? $order->getActualWeight() : $order->itemsWeight();

        $length = $order->getLength();
        $width = $order->getWidth();
        $height = $order->getHeight();

        $OVER_LONG_PRICE = 16.5; // 超长附加费
        $OVER_WEIGHT_PRICE = 20; // 超重附加费
        $OVER_LARGE_PRICE = 100; // 超大件附加费

        // 几个附加费，初始化为0
        $priceList = [
            'over_long_price' => 0,
            'over_weight_price' => 0,
            'over_large_price' => 0,
        ];

        $lengthArr = [$length, $width, $height];
        rsort($lengthArr);

        $calcLength = $length + ($width + $height) * 2;

        $overlength = $calcLength > 330 && $calcLength < 419;
        $overlength2 = $calcLength >= 266 && $calcLength <= 330;
        // 90lb = 40500g
        $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 40500 : 0;

        $calcWeight = max($weight, $overlengthWeight);
        // 50lb = 22500g
        $overWeight = $calcWeight > 22500;

        // 超长附加费
        if (($lengthArr[0] >= 121 && $lengthArr[0] <= 243) || $lengthArr[1] > 76 || $overlength2) {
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
                "over_long" => ($overlength || $overlength2 || $lengthArr[0] > 121 || $lengthArr[1] > 76),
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
}
