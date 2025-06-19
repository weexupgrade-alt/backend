<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;

class UpsMailInnovationsReturnChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'UPS_Mail_Innovations_Return';
    public string $class = 'US_UPS';
    protected string $name = 'UPS Mail Innovations Return';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = '邮政退件渠道';
    protected string $english_name = 'UPS Mail Innovations Return';
    protected string $api = 'ups';
    protected string $price_table = 'ups_mail_return';
    protected string $zone_table = 'ups_mail_return';
    protected $tracking_url = 'https://wwwapps.ups.com/tracking/tracking.cgi?tracknum=';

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
        $attributes['label_image_params'] = $this->getLabelImageParams();
        $attributes['tracking_url'] = $this->tracking_url;
        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * @return array
     * 旺季时间段
     */
    public function getBusySeasonTimeSlot(): array
    {
        return [
            'start_at' => '2024-01-01',
            'end_at'   => '2024-01-13', // 截止日期是计算到了当天最后一毫秒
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
     * 获取住宅地址旺季附加费收费金额
     * residential_extra_price
     */
    public function getResidentialExtraPrice(): float
    {
        return 2.2;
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

        $priceList = [
            'over_long_price' => 0,
            'over_weight_price' => 0,
            'over_large_price' => 0,
        ];

        if ($length >= 50 || $width >= 50 || $height >= 50) {
            $priceList['over_long_price'] = 5;
        }

        if ($length >= 70 || $width >= 70 || $height >= 70) {
            $priceList['over_long_price'] = 15;
        }

        $price = max($priceList);

        //都是超长附加费
        if ($withOverResults) {
            return array_merge([
                "extra_price" => $price,
                "over_long" => $price > 0, /** @phpstan-ignore-line */
                "meta" => [
                    'weight' => $actualWeight,
                    'length' => $length,
                    'width' => $width,
                    'height' => $height,
                ],
            ], $priceList);
        }

        return $price;
    }

    /**
     * @return array
     * 获取标签图片参数
     * label_image_params
     */
    public function getLabelImageParams(): array
    {
        return [
            'rotate' => '90'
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
            'y' => '25'
        ];
    }

    /**
     * 将超长、超重、超大附加费的数据以 Array 格式返回
     * @return array
     */
    public function getOverExtraPriceJson()
    {
        return [
            'over_long_price'   => ['range' => ['(50-70' => 5,'(70-INF' => 15], 'param' => ['Length','Width','Height']],
            'over_weight_price' => 0,
            'over_large_price'  => 0,
            'over_long_rule'    => ['or' => ['Length > 50','Width > 50','Height >50']],
            'over_weight_rule'  => [],
            'over_large_rule'   => [],
            'price_group_rule'  => 'max',
        ];
    }
}
