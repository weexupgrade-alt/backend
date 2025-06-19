<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;

class PostCadChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'CA';
    public string $key = 'POST_CAD';

    protected $OVER_LONG_PRICE = 28; // 超长附加费
    protected $OVER_WEIGHT_PRICE = 0; // 超重附加费
    protected $OVER_LARGE_PRICE = 0; // 超大件附加费

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置


        $attributes['busy_season_time_slot'] = $this->getBusySeasonTimeSlot();
        $attributes['busy_season_price'] = $this->getBusySeasonPrice();
        $attributes['residential_extra_time'] = $this->getResidentialExtraTime();
        $attributes['residential_extra_price'] = '0';
        $attributes['domestic_channel'] = $this->isDomesticChannel();
        $attributes['label_watermark_params'] = $this->getLabelWatermarkParams();
        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    protected string $name = 'POST CAD';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = 'POST CAD 地面服务';
    protected string $english_name = 'POST CAD Ground';
    protected string $api = 'post_cad';
    public string $class = 'CA_POST';
    protected string $zone_table = 'post_cad_ground';
    protected string $price_table = 'post_cad_ground';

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
        // 90lb = 40500g; note: 当前渠道应该只收取超长附加费，如果后续确定不收取超重附加费，需要去掉相关计算逻辑
        $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 40500 : 0;

        $calcWeight = max($actualWeight, $overlengthWeight);
        // 50lb = 22500g； note: 当前渠道应该只收取超长附加费，如果后续确定不收取超重附加费，需要去掉相关计算逻辑
        $overWeight = $calcWeight > 22500;

        // 超长附加费
        if ($lengthArr[0] > 100 || $lengthArr[1] > 100 || $lengthArr[2] > 100) {
            $priceList['over_long_price'] = $this->OVER_LONG_PRICE;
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
                "over_long" => ($lengthArr[0] > 100 || $lengthArr[1] > 100 || $lengthArr[2] > 100),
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

    /**
     * 是否是国内渠道
     * @return bool
     */
    public function isDomesticChannel(): bool
    {
        return true;
    }

    /**
     * @return array
     * 旺季时间段
     */
    public function getBusySeasonTimeSlot(): array
    {
        return [
            'start_at' => date('Y') . '-01-01',
            'end_at'   => date('Y') . '-12-31', // 截止日期是计算到了当天最后一毫秒
        ];
    }

    /**
     * @return array
     * 旺季附加费的配置
     */
    public function getBusySeasonPrice(): array
    {
        return [
            'large'       => 0,  //超大旺季附加费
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
            'y' => '165'
        ];
    }

    /**
     * 将超长、超重、超大附加费的数据以 Array 格式返回
     * @return array
     */
    public function getOverExtraPriceJson()
    {
        return [
            'over_long_price'   => $this->OVER_LONG_PRICE,
            'over_weight_price' => $this->OVER_WEIGHT_PRICE,
            'over_large_price'  => $this->OVER_LARGE_PRICE,
            'over_long_rule'    => ['or' => ['Length > 100','Width > 100','Height > 100']],
            'over_weight_rule'  => [],
            'over_large_rule'   => [],
            'price_group_rule'  => 'max',
        ];
    }
}
