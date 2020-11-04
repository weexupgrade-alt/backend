<?php

namespace App\Services\Logistics\Chukouyi;

use App\Helper;
use App\WeightConverter;
use App\DimensionWithUnit;

class FedEx extends DirectOrder
{
    protected static $accessTokenKey = 'fedex_access_token';
    protected static $refreshTokenKey = 'fedex_refresh_token';

    protected static $shippingChannelKey = 'FedEx';
    protected static $shippingChannelName = 'fedex';

    protected function getLocation()
    {
        return "ON";
    }

    public function setBillThirdParty($key = null)
    {
    }

    /**
     * 计算渠道额外的价格
     * @param bool $withOverResults
     * @return mixed
     * @throws \App\Exceptions\LogicException
     */
    public function extraPrice($withOverResults=false)
    {
        $channel = $this->order->getShippingChannel();
        $volumeParam = $channel->getAttribute('vol_weight_parameter', 7000);

        $price = 0;
        $weight = (new WeightConverter($this->order->weight, 'g'))->getWeightInUnit('lb');

        $length =  DimensionWithUnit::dimensionInUnit($this->order->length, 'cm');
        $width =  DimensionWithUnit::dimensionInUnit($this->order->width, 'cm');
        $height =  DimensionWithUnit::dimensionInUnit($this->order->height, 'cm');

        $calcLength = $length + ($width + $height) * 2;

        $overlength = $calcLength > 330 && $calcLength <= 419;
        $overlengthWeight = $overlength ? 90 : 0;

        // 长*宽*高/体积重系数 单位为kg；乘以1000转化为g；再转化为磅
        $volumeWeight = round(($length * $width * $height / $volumeParam), 2) * 1000;
        $volumeWeight = (new WeightConverter($volumeWeight, 'g'))->getWeightInUnit('lb');

        $calcWeight = max($weight, $volumeWeight, $overlengthWeight);
        $overWeight = $calcWeight > 50;

        $lengthArr = [$length, $width, $height];
        rsort($lengthArr);

        if ($overlength) {
            $price += 85;
        } else {
            if ($lengthArr[0] > 121 || $lengthArr[1] > 76) {
                $price += 12;
            }
            if ($overWeight) {
                $price += 12;
            }
        }

        if ($withOverResults) {
            return [
                "extra_price" => $price,
                "over_long" => ($overlength || $lengthArr[0] > 121 || $lengthArr[1] > 76),
                "over_long_weight" => $overlengthWeight,
                "over_weight" => $overWeight,
            ];
        }

        return $price;
    }
}
