<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\Helper;
use App\Exceptions\LogicException;
use App\Models\ChannelsPriceTable;
use App\OutboundOrder;
use App\RangeMatcher;
use App\ReturnOrder;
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

    //退件价格表后缀
    const RETURN_ORDER_PRICE_TABLE_SUFFIX = '-return_order';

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
     * @return float
     */
    public function getResidentialExtraPrice(): float
    {
        return $this->attributes['residential_extra_price'];
    }

    /**
     * find witch price table data will be use
     *
     * if use save it's custom price table using it
     * other wist using pre config price table
     * @return array|null
     */
    public function getPriceTable(ShippingOrderInterface|null $order = null, $tableType = 'price_table')
    {
        $isReturnOrder = false;
        if (!is_null($order)) {
            $isReturnOrder = $order instanceof ReturnOrder;
        }
        //有配置价格表
        if (isset($this->attributes[$tableType])) {
            if (is_array($this->attributes[$tableType])) {
                //价格表数组
                return $this->attributes[$tableType];
            } else {
                // 从数据库 or 缓存拿取价格表
                $key = $this->getAttribute('key');
                $warehouseId = null;
                $priceTableAttribute = $this->attributes['price_table'] ?? null;
                //fedex_large 退件价格表和出库单使用不一样，退件在原价格表名称加上-RETURN_ORDER 后缀来区分
                if ($isReturnOrder) {
                    $key = $key . strtoupper(self::RETURN_ORDER_PRICE_TABLE_SUFFIX);
                    $priceTableAttribute = $priceTableAttribute ? $priceTableAttribute . self::RETURN_ORDER_PRICE_TABLE_SUFFIX : $priceTableAttribute;
                }
                $priceTable = ChannelsPriceTable::getData($key, $warehouseId, $priceTableAttribute);
                return $priceTable;
            }
        } else {
            return null;
        }
    }

    /**
     * 获取退件价格表
     * @return string|array
     */
    public function getReturnOrderPriceTableJson()
    {
        // 从数据库or缓存拿取价格表
        $key = $this->getAttribute('key');
        $warehouseId = null;
        $priceTableKey = $key;
        $priceTableAttribute = $this->attributes['price_table'] ?? null;
        //fedex_large 退件价格表和出库单使用不一样，退件在原价格表名称加上-RETURN_ORDER 后缀来区分
        $priceTableKey = $priceTableKey . strtoupper(self::RETURN_ORDER_PRICE_TABLE_SUFFIX);
        $priceTableAttribute = $priceTableAttribute ? $priceTableAttribute . self::RETURN_ORDER_PRICE_TABLE_SUFFIX : $priceTableAttribute;
        // 根据配置，选择用户面板是从文件获取数据还是从缓存和数据库获取数据
        if (ChannelsPriceTable::$isUserPanelGetDataForFile) {
            $priceTableFilePath = config_path() . '/shipping/price_tables/' . $priceTableAttribute . '.csv';
            if (!file_exists($priceTableFilePath)) {
                return [];
            }
            return file_get_contents($priceTableFilePath);
        }
        $priceTable = ChannelsPriceTable::getData($priceTableKey, $warehouseId, $priceTableAttribute);
        if (!$priceTable) {
            return [];
        }

        $strTitle = '';
        $str = '';
        foreach ($priceTable as $row) {
            if (strlen($strTitle) == 0) {
                foreach ($row as $key => $value) {
                    $strTitle .= $key . ',';
                }
                $strTitle = rtrim($strTitle, ',');
            }
            $str .= implode(',', $row) . PHP_EOL;
        }
        // 按照之前的数据格式返回。
        return $strTitle . PHP_EOL . $str;
    }

    /**
     * 获取体积参数
     * 默认 获取文件数据，子类可根据具体渠道需求重写
     * vol_weight_parameter
     */
    public function getVolWeightParameter($isReturnOrder = false)
    {
        //fedex_large 退件 体积重不一致，要从extra_params.return_order_vol_weight_parameter 里获取体积重。
        if ($isReturnOrder) {
            $extraParams = $this->getExtraParamsJson();
            return $extraParams['return_order_vol_weight_parameter'] ?? null;
        }
        return $this->getAttribute('vol_weight_parameter') ?? null;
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
        $calcVolume = $length * $width * $height;

        // 330CM<【长+（宽+高）*2】＜407CM
        $overlength = $calcLength > 330 && $calcLength < 407;
        //【长+2*（宽+高)】≥266CM
        $overlength2 = $calcLength >= 266;
        // 90lb = 40500g
        // 加收超大件附加费的包裹，计费重不足 40500G，按照 40500G 计算
        $overlengthWeight = ($overlength || ($lengthArr[0] > 243 && $lengthArr[0] < 272) || ($weight > 49500 && $weight <= 67500) || $calcVolume > 260000) ? $this->OVER_LARGE_WEIGHT : 0;

        $calcWeight = max($weight, $overlengthWeight);
        // 50lb = 22500g
        // 超重附加费：包裹实重＞22500G， 新增 && 实重≤49500G
        $overWeight = $calcWeight > 22500 && $calcWeight <= 49500;

        // 超长附加费
        // 包裹最长边≥121CM且≤243CM || 或第二长边＞76CM || 或【长+2*（宽+高)】≥266CM
        // 超长附加费：长宽高＞156000CM³（立方厘米）
        if (($lengthArr[0] >= 121 && $lengthArr[0] <= 243) || $lengthArr[1] > 76 || $overlength2 || $calcVolume > 156000) {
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
                $calcWeight = $minimumWeight;
                $overlengthWeight = $minimumWeight;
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
        // 或 243CM<最长边<272CM
        // 超大件附加费：新增包裹实重＞49500G≤67500G；或 长宽高＞260000CM³（立方厘米）
        if ($overlength || ($lengthArr[0] > 243 && $lengthArr[0] < 272) || ($weight > 49500 && $weight <= 67500) || $calcVolume > 260000) {
            foreach ($this->OVER_LARGE_PRICE as $range => $overLargePrice) {
                $mather = new RangeMatcher($range);
                if ($mather->matching($shippingZone)) {
                    $priceList['over_large_price'] = $overLargePrice;
                    break;
                }
            }

            // 触发超大附加费的包裹，计费重不足40500G，按照 40500G 计算
            $minimumWeight = $this->OVER_LARGE_WEIGHT;
            if ($calcWeight < $minimumWeight) {
                $calcWeight         = $minimumWeight;
                $overlengthWeight   = $minimumWeight;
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
                "over_long" => ($overlength2 || ($lengthArr[0] >= 121 && $lengthArr[0] <= 243) || $lengthArr[1] > 76 || $calcVolume > 156000),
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
