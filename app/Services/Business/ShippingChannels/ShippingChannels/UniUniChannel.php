<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\Exceptions\LogicException;
use App\ShippingChannel;
use App\ShippingOrderInterface;

class UniUniChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'UNIUNI';
    public string $class = 'US_UNIUNI';
    protected string $name = 'UNIUNI';
    protected string $chinese_name = 'UNIUNI';
    protected string $english_name = 'UNIUNI';
    protected string $api = 'uniuni';
    protected string $price_table = 'uniuni';
    protected string $zone_table = 'uniuni_zone';

    protected $OVER_LONG_PRICE = 15; // 超长附加费
    protected $OVER_WEIGHT_PRICE = 0; // 超重附加费
    protected $OVER_LARGE_PRICE = 30; // 超大件附加费
    protected $tracking_url = 'https://www.uniuni.com/tracking/#tracking-detail?no=';

    public function applyConfig(array $attributes): void
    {
        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * 获取附加费，渠道配置文件中的 extra_price_func 方法，迁移到此处执行
     * @param ShippingOrderInterface $order
     * @param bool $withOverResults
     */
    public function getExtraPrice(ShippingOrderInterface $order, $withOverResults = false)
    {
        $actualWeight = !empty($order->getActualWeight()) ? $order->getActualWeight() : $order->itemsWeight();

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

        $calcLength = $length * $width * $height;

        $overlength = $calcLength > 27000;

        // 超长附加费
        if ($lengthArr[0] > 50) {
            $priceList['over_long_price'] = $this->OVER_LONG_PRICE;
        }
        // 超大件附加费；
        if ($overlength) {
            $priceList['over_large_price'] = $this->OVER_LARGE_PRICE;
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

    public function getZoneOfPostalCode($shipToPostalCode, $warehouseId = null)
    {
        // UniUni的邮编都是5位数字,有前置0。分区zone为数字1~8
        // 添加其他邮编对应分区zone，格式 [仓库id => [ 邮编 => 分区zone]] or [邮编 => 分区zone]
        $otherPostalCodeZones = [
            /*'1' => [
                '29910' => '5',
            ],*/
        ];
        /** @psalm-suppress TypeDoesNotContainType */
        if (!empty($otherPostalCodeZones)) { /** @phpstan-ignore-line */
            $otherRetZone = null;
            $shipToPostalCodeUc = strtoupper($shipToPostalCode);
            if (is_null($warehouseId)) {
                if (isset($otherPostalCodeZones[$shipToPostalCodeUc])) { /** @phpstan-ignore-line */
                    $otherRetZone = $otherPostalCodeZones[$shipToPostalCodeUc];
                }
            } else {
                if (isset($otherPostalCodeZones[$warehouseId][$shipToPostalCodeUc])) {
                    $otherRetZone = $otherPostalCodeZones[$warehouseId][$shipToPostalCodeUc];
                }
            }
            if (!is_null($otherRetZone)) {
                //分区zone为数字1~8
                if (is_numeric($otherRetZone) && $otherRetZone >= 1 && $otherRetZone <= 8) {
                    return $otherRetZone;
                }
            }
        }
        // 调用父类getZoneOfPostalCode
        return parent::getZoneOfPostalCode($shipToPostalCode, $warehouseId);
    }
}
