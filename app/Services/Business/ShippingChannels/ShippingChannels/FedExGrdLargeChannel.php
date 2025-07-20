<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\BulkOutboundOrder;
use App\Helper;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\RangeMatcher;
use App\ShippingChannel;
use App\ShippingOrderInterface;

class FedExGrdLargeChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'FedEx_GRD_LARGE';
    public string $class = 'US_FEDEX';
    protected string $name = 'FedEx GROUND LARGE';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = 'FedEx 地面服务 大货';
    protected string $english_name = 'FedEx GROUND Large';
    protected string $api = 'fedex_large';
    protected string $zone_table = 'fedex_zone';
    protected string $price_table = 'fedex_ground_large';
    protected $tracking_url = 'https://www.fedex.com/apps/fedextrack/index.html?tracknumbers=';
    // 超长附加费
    protected $OVER_LONG_PRICE = [
        '2-4' => 6,
        '5-6' => 6.5,
        '7-8' => 7
    ];
    // 超重附加费
    protected $OVER_WEIGHT_PRICE = [
        '2-4' => 8.5,
        '5-6' => 9,
        '7-8' => 9.5
    ];
    // 超大件附加费
    protected $OVER_LARGE_PRICE = [
        '2-4' => 75,
        '5-6' => 85,
        '7-8' => 90
    ];

    protected $OVER_LARGE_WEIGHT = 40500;
    protected $OVER_LONG_WEIGHT = 18450;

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
        $attributes['tracking_url'] = $this->tracking_url;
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
     * @return float
     */
    public function getResidentialExtraPrice(): float
    {
        return 0.6;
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

        // 用于计算渠道额外的价格时需要使用到的额外条件
        try {
            $shippingZone = $this->getShippingZoneFromOrder($order);
            if (!$shippingZone) {
                throw new LogicException(Helper::trans('fed-ex-grd-large-channel.get-extra-price.missing-postal-zone-param'));
            }
        } catch (\Throwable $th) {
            throw new LogicException(Helper::trans('fed-ex-grd-large-channel.get-extra-price.missing-postal-zone-param'));
        }


        if ($shippingZone < 2 || $shippingZone > 8) {
            throw new LogicException(Helper::trans('fed-ex-grd-large-channel.get-extra-price.postal-zone-not-recognized'));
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

        $overlength = $calcLength > 330 && $calcLength <= 407;
        $overlength2 = $calcLength >= 266 && $calcLength <= 330;
        // 90lb = 40500g
        // 加收超大件附加费的包裹，计费重不足 40500G，按照 40500G 计算
        $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? $this->OVER_LARGE_WEIGHT : 0;

        $calcWeight = max($weight, $overlengthWeight);
        // 50lb = 22500g
        $overWeight = $calcWeight > 22500;

        // 超长附加费
        if (($lengthArr[0] >= 121 && $lengthArr[0] <= 243) || $lengthArr[1] > 76 || $overlength2) {
            foreach ($this->OVER_LONG_PRICE as $range => $overLongPrice) {
                $mather = new RangeMatcher($range);
                if ($mather->matching($shippingZone)) {
                    $priceList['over_long_price'] = $overLongPrice;
                    break;
                }
            }
            // 触发超长附加费的包裹，计费重不足18450G,按照18450G计算
            $minimumWeight = $this->OVER_LONG_WEIGHT;
            if ($calcWeight < $minimumWeight) {
                $calcWeight         = $minimumWeight;
                $overlengthWeight   = $minimumWeight;
            }
        }

        // 超重附加费
        if ($overWeight) {
            foreach ($this->OVER_WEIGHT_PRICE as $range => $overWeightPrice) {
                $mather = new RangeMatcher($range);
                if ($mather->matching($shippingZone)) {
                    $priceList['over_weight_price'] = $overWeightPrice;
                    break;
                }
            }
        }

        // 超大件附加费；
        if ($overlength || $lengthArr[0] > 243) {
            foreach ($this->OVER_LARGE_PRICE as $range => $overLargePrice) {
                $mather = new RangeMatcher($range);
                if ($mather->matching($shippingZone)) {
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

    /**
     * @return array
     * 旺季时间段
     */
    public function getBusySeasonTimeSlot(): array
    {
        return [
            'start_at' => '2024-01-01',
            'end_at'   => '2025-01-19', // 截止日期是计算到了当天最后一毫秒
        ];
    }

    /**
     * @return array
     * 旺季附加费的配置
     */
    public function getBusySeasonPrice(): array
    {
        return [
            // 时间必须完全衔接，注意 >= 和 <
            'stages' => [
                [
                    // 2024-09-30 ~ 2024-11-24
                    '>=' => '2024-09-30 00:00:00',
                    '<' => '2024-11-25 00:00:00',
                    'large' => 50,  //超大旺季附加费
                    'long_weight' => 4.6, //超长超重旺季附加费
                ],
                [
                    // 2024-11-25 ~ 2024-12-29
                    '>=' => '2024-11-25 00:00:00',
                    '<' => '2024-12-30 00:00:00',
                    'large' => 59,  //超大旺季附加费
                    'long_weight' => 5.9, //超长超重旺季附加费
                ],
                [
                    // 2024-12-29 ~ 2025-01-19
                    '>=' => '2024-12-30 00:00:00',
                    '<' => '2025-01-20 00:00:00',
                    'large' => 50,  //超大旺季附加费
                    'long_weight' => 4.6, //超长超重旺季附加费
                ],
            ],
            // 如stages的时间皆未命中，则取此处的金额
            'large' => 50,  //超大旺季附加费
            'long_weight' => 4.6, //超长超重旺季附加费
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
     * 获取水印标签参数
     * label_watermark_params
     */
    public function getLabelWatermarkParams(): array
    {
        return[
            'g' => 'sw',
            'x' => '5',
            'y' => '190'
        ];
    }

    /**
     * 将超长、超重、超大附加费的数据以 Array 格式返回
     * @return array
     */
    public function getOverExtraPriceJson()
    {
        return [
            'over_long_price'   => ['range' => $this->OVER_LONG_PRICE, 'params' => 'shipping_zone'],
            'over_weight_price' => ['range' => $this->OVER_WEIGHT_PRICE, 'params' => 'shipping_zone'],
            'over_large_price'  => ['range' => $this->OVER_LARGE_PRICE, 'params' => 'shipping_zone'],
            'over_long_rule'    => ['or' => [['and' => ['Length >= 121','Length <= 243']], 'Width > 76',['and' => ['Length+(Width+Height)*2 >= 266','Length+(Width+Height)*2 <= 330']]]],
            'over_weight_rule'  => ['or' => ['Length > 243', 'Weight > 22500',['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
            'over_large_rule'   => ['or' => ['Length > 243', ['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
            'over_large_weight' => $this->OVER_LARGE_WEIGHT,
            'over_long_weight' => $this->OVER_LONG_WEIGHT,
        ];
    }
}
