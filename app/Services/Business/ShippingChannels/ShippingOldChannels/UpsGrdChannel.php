<?php

namespace App\Services\Business\ShippingChannels\ShippingOldChannels;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Helper;
use App\ReturnOrder;
use App\ShippingOldChannel;
use App\ShippingOrderInterface;

class UpsGrdChannel extends ShippingOldChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    public function getShippingPrice(ShippingOrderInterface $order)
    {
        $shippingCharge = parent::getShippingPrice($order);

        // 使用 UPS Ground 渠道退件 价格固定加 1.5
        $class = get_class($order);
        if (ReturnOrder::class == $class || strpos($class, 'ReturnOrder') !== false) {
            $shippingCharge += 1.5;
        }

        return $shippingCharge;
    }

    /**
     * 验证第三方账号
     * @return true|null
     */
    public function validateThirdPartyAccount(OutboundOrder|BulkOutboundOrder $order): bool|null
    {
        if ($order->order_type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
            if (!$order->bill_third_party_account || !$order->bill_third_party_postal_code) {
                throw new LogicException(Helper::trans('shipping-channel.common.bill-third-party-account-required'));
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
    public function canChangeAddress(OutboundOrder $order): bool
    {
        foreach ($order->boxes as $box) {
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
     * 是否为 api 设置 bill thrid party 信息
     * 默认 否
     * @return bool
     */
    public function isSetBillThirdPartyInApi(): bool
    {
        return true;
    }

    /**
     * 是否支持退件
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isSupportReturnOrder(): bool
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
        $actualWeight = !empty($order->getActualWeight()) ? $order->getActualWeight() : $order->itemsWeight();

        $length = $order->getLength();
        $width = $order->getWidth();
        $height = $order->getHeight();

        $OVER_LONG_PRICE = 14; // 超长附加费
        $OVER_WEIGHT_PRICE = 19; // 超重附加费
        $OVER_LARGE_PRICE = 91; // 超大件附加费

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
}
