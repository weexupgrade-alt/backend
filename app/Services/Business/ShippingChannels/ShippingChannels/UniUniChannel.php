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

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        $attributes['domestic_channel'] = $this->isDomesticChannel();
        $attributes['volume_equation'] = $this->getVolumeEquation();
        $attributes['label_watermark_params'] = $this->getLabelWatermarkParams();
        $attributes['volume_limit'] = $this->getVolumeLimit();
        $attributes['busy_season_time_slot'] = $this->getBusySeasonTimeSlot();
        $attributes['busy_season_price'] = $this->getBusySeasonPrice();
        $attributes['residential_extra_time'] = $this->getResidentialExtraTime();
        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * 获取水印标签参数
     * label_watermark_params
     */
    public function getLabelWatermarkParams(): array
    {
        return [
            'g' => 'sw',
            'x' => '5',
            'y' => '25'
        ];
    }

    /**
     * 是否是国内渠道
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isDomesticChannel(): bool
    {
        return true;
    }

    public function getVolumeLimit(): string
    {
        return '<27000';
    }

    /**
     * @return array
     * 旺季时间段
     */
    public function getBusySeasonTimeSlot(): array
    {
        return [
            'start_at' => date('Y') . '-01-01',
            'end_at' => date('Y') . '-12-31', // 截止日期是计算到了当天最后一毫秒
        ];
    }

    /**
     * @return array
     * 旺季附加费的配置
     */
    public function getBusySeasonPrice(): array
    {
        return [
            'large' => 0,  //超大旺季附加费
            'long_weight' => 0, //超长超重旺季附加费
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
            'end_at' => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
        ];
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

    /**
     * 将超长、超重、超大附加费的数据以 Array 格式返回
     * @return array
     */
    public function getOverExtraPriceJson()
    {
        return [
            'over_long_price'           => $this->OVER_LONG_PRICE,
            'over_weight_price'         => $this->OVER_WEIGHT_PRICE,
            'over_large_price'          => $this->OVER_LARGE_PRICE,
            'over_long_rule'            => ['Length > 50'],
            'over_long_overlay_charge'  => true,
            'over_weight_rule'          => [],
            'over_large_rule'           => ['Length * Width * Height > 27000'],
            'over_large_overlay_charge' => true,
        ];
    }
}
