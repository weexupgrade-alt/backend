<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Helper;
use App\ShippingChannel;
use App\ShippingOrderInterface;

class FedExGrdChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'FedEx_GRD';
    public string $class = 'US_FEDEX';
    protected string $name = 'FedEx GROUND SMALL';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = 'FedEx 地面服务 小货';
    protected string $english_name = 'FedEx GROUND Small';
    protected string $api = 'fedex';
    protected string $zone_table = 'fedex_zone';
    protected string $price_table = 'fedex_ground';
    protected $tracking_url = 'https://www.fedex.com/apps/fedextrack/index.html?tracknumbers=';

    protected $OVER_LONG_PRICE = 16.5; // 超长附加费
    protected $OVER_WEIGHT_PRICE = 20; // 超重附加费
    protected $OVER_LARGE_PRICE = 100; // 超大件附加费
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
        $attributes['tracking_url'] = $this->tracking_url;
        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * 验证第三方账号
     * @return true|null
     */
    public function validateThirdPartyAccount(OutboundOrder $order): bool|null
    {
        if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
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
     * 获取住宅地址旺季附加费收费金额
     * residential_extra_price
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
        $weight = !empty($order->getActualWeight()) ? $order->getActualWeight() : $order->itemsWeight();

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

        $overlength = $calcLength > 330 && $calcLength < 419;
        $overlength2 = $calcLength >= 266 && $calcLength <= 330;
        // 90lb = 40500g
        $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? $this->OVER_LARGE_WEIGHT : 0;

        $calcWeight = max($weight, $overlengthWeight);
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
