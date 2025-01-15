<?php

namespace App\Services\ShippingChannels;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\ShippingChannel;
use App\ShippingOrderInterface;

class FedExGrdLargeChannel extends ShippingChannel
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
     * @return bool
     */
    public function validateThirdPartyAccount(OutboundOrder|BulkOutboundOrder $order): bool
    {
        if ($order->order_type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
            if (!$order->bill_third_party_account || !$order->bill_third_party_postal_code) {
                throw new LogicException('bill third party account required.');
            }
            return true;
        }

        return true;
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
        /** @param ShippingChannel $channel */
        $channel = $order->getShippingChannel();
        // 用于计算渠道额外的价格时需要使用到的额外条件
        $extraParams = [
            'totalVolume' => $order->totalVolume(),
            'shippingZone' => $channel->getShippingZoneFromOrder($order), // 区域在计算运费时已经计算过
        ];

        // 超长附加费
        $OVER_LONG_PRICE = [
            '2-4' => 6,
            '5-6' => 6.5,
            '7-8' => 7
        ];
        // 超重附加费
        $OVER_WEIGHT_PRICE = [
            '2-4' => 8.5,
            '5-6' => 9,
            '7-8' => 9.5
        ];
        // 超大件附加费
        $OVER_LARGE_PRICE = [
            '2-4' => 75,
            '5-6' => 85,
            '7-8' => 90
        ];

        // 不同区域对应不同的超大件附加费
        if (!isset($extraParams['shippingZone'])) {
            throw new \App\Exceptions\LogicException('缺少邮编分区参数');
        }
        $shippingZone = $extraParams['shippingZone'];
        if ($shippingZone < 2 || $shippingZone > 8) {
            throw new \App\Exceptions\LogicException('获取附加费时未识别到邮编分区');
        }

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
        // 加收超大件附加费的包裹，计费重不足 40500G，按照 40500G 计算
        $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 40500 : 0;

        $calcWeight = max($weight, $overlengthWeight);
        // 50lb = 22500g
        $overWeight = $calcWeight > 22500;

        // 超长附加费
        if (($lengthArr[0] >= 121 && $lengthArr[0] <= 243) || $lengthArr[1] > 76 || $overlength2) {
            foreach ($OVER_LONG_PRICE as $range => $overLongPrice) {
                list($start, $end) = explode('-', $range);
                if ($shippingZone >= $start && $shippingZone <= $end) {
                    $priceList['over_long_price'] = $overLongPrice;
                    break;
                }
            }
            // 触发超长附加费的包裹，计费重不足18450G,按照18450G计算
            $calcWeight < 18450 && $calcWeight = 18450;
        }

        // 超重附加费
        if ($overWeight) {
            foreach ($OVER_WEIGHT_PRICE as $range => $overWeightPrice) {
                list($start, $end) = explode('-', $range);
                if ($shippingZone >= $start && $shippingZone <= $end) {
                    $priceList['over_weight_price'] = $overWeightPrice;
                    break;
                }
            }
        }

        // 超大件附加费；
        if ($overlength || $lengthArr[0] > 243) {
            foreach ($OVER_LARGE_PRICE as $range => $overLargePrice) {
                list($start, $end) = explode('-', $range);
                if ($shippingZone >= $start && $shippingZone <= $end) {
                    $priceList['over_large_price'] = $overLargePrice;
                    break;
                }
            }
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
