<?php

namespace App\Services\ShippingNewChannels;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\RangeMatcher;
use App\ShippingNewChannel;
use App\ShippingOrderInterface;

class FedExGrdLargeChannel extends ShippingNewChannel
{
    protected $attributes;
    protected string $name = 'FedEx GROUND LARGE';
    protected string $chinese_name = 'FedEx 地面服务 大货';
    protected string $english_name = 'FedEx GROUND Large';
    protected string $api = 'fedex_large';
    protected string $zone_table = 'fedex_zone';
    protected string $price_table = 'fedex_ground_large';
    protected string $tracking_url = 'https://www.fedex.com/apps/fedextrack/index.html?tracknumbers=';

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

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * @return array
     * 获取 Api 参数
     */
    public function getApiParams(): array
    {
        return [
            'Service' => [
                'Code' => 'ULC',
            ],
            // 自有FedEx渠道，支持签名费
            'sigconPrice' => 5,
            'requiredMeta' => ['service'],
            'switch' => [],
        ];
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
                throw new \App\Exceptions\LogicException('缺少邮编分区参数');
            }
        } catch (\Throwable $th) {
            throw new \App\Exceptions\LogicException('缺少邮编分区参数');
        }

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

        $overlength = $calcLength > 330 && $calcLength <= 407;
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
                $mather = new RangeMatcher($range);
                if ($mather->matching($shippingZone)) {
                    $priceList['over_long_price'] = $overLongPrice;
                    break;
                }
            }
            // 触发超长附加费的包裹，计费重不足18450G,按照18450G计算
            $minimumWeight = 18450;
            if ($calcWeight < $minimumWeight) {
                $calcWeight         = $minimumWeight;
                $overlengthWeight   = $minimumWeight;
            }
        }

        // 超重附加费
        if ($overWeight) {
            foreach ($OVER_WEIGHT_PRICE as $range => $overWeightPrice) {
                $mather = new RangeMatcher($range);
                if ($mather->matching($shippingZone)) {
                    $priceList['over_weight_price'] = $overWeightPrice;
                    break;
                }
            }
        }

        // 超大件附加费；
        if ($overlength || $lengthArr[0] > 243) {
            foreach ($OVER_LARGE_PRICE as $range => $overLargePrice) {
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
     * 获取渠道的尺寸方程
     * dimension_equation
     */
    public function getDimensionEquation(): string
    {
        return 'L+2(W+H)';
    }

    /**
     * 获取体积参数
     * 默认 获取文件数据，子类可根据具体渠道需求重写
     * vol_weight_parameter
     */
    public function getVolWeightParameter(): int
    {
        return 8000;
    }

    /**
     * @return bool
     * 是否使用仓库分区
     * 默认 否，子类可根据具体渠道需求重写
     */
    public function isUseWarehouseZone(): bool
    {
        return true;
    }

    /**
     * @return bool
     * 是否使用偏远地区
     */
    public function isUseRemoteZone(): bool
    {
        return true;
    }

    /**
     * 获取偏远地区附加费表
     * remote_extra_table
     * 默认 不支持null，子类可根据具体渠道需求重写
     */
    public function getRemoteExtraTable(): string
    {
        return 'fedex_zone';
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
     * @return string
     * 渠道重量限制
     * weight_limit
     */
    public function getWeightLimit(): string
    {
        return '0-67500)';
    }

    /**
     * @return string
     * 渠道宽度限制
     * width_limit
     */
    public function getWidthLimit(): string
    {
        return '<272';
    }

    /**
     * @return string
     * 渠道长度限制
     * length_limit
     */
    public function getLengthLimit(): string
    {
        return '<272';
    }

    /**
     * @return string
     * 渠道高度限制
     * height_limit
     */
    public function getHeightLimit(): string
    {
        return '<272';
    }

    /**
     * 获取渠道的尺寸限制
     * @return string
     * dimension_limit
     */
    public function getDimensionLimit(): string
    {
        return '<=407';
    }

    /**
     * @return array
     * 获取偏远附加费
     * remote_extra_price
     */
    public function getRemoteExtraPriceValue(): array
    {
        return [
            'zonea' => 3.5,
            'zoneb' => 4,
            'mountainous' => 18,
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
}
