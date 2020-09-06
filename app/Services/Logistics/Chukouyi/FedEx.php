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
     * @return int
     */
    public function extraPrice()
    {
        $channel = $this->order->getShippingChannel();
        $volumeParam = $channel->getAttribute('vol_weight_parameter', 7000);

        $price = 0;
        $weight = (new WeightConverter($this->order->weight, 'g'))->getWeightInUnit('lb');

        $length =  DimensionWithUnit::dimensionInUnit($this->order->length, 'cm');
        $width =  DimensionWithUnit::dimensionInUnit($this->order->width, 'cm');
        $height =  DimensionWithUnit::dimensionInUnit($this->order->height, 'cm');

        $calcLength = $length + ($width + $height) * 2;
        Helper::custom_logs('order', "Calc extraPrice dimensions => " . json_encode([$this->order->orderId, $length, $width, $height]));

        $overlength = $calcLength > 330 && $calcLength <= 419;
        $overlengthWeight = $overlength ? 90 : 0;
        $volumeWeight = $length * $width * $height / $volumeParam;
        $calcWeight = max($weight, $volumeWeight, $overlengthWeight);
        Helper::custom_logs('order', "Calc extraPrice weight => " . json_encode([$this->order->orderId, $weight, $volumeWeight, $overlengthWeight]));

        $lengthArr = [$length, $width, $height];
        rsort($lengthArr);

        if ($overlength) {
            $price += 85;
        } else {
            if ($lengthArr[0] > 121 || $lengthArr[1] > 76) {
                $price += 12;
            }
            if ($calcWeight > 50) {
                $price += 12;
            }
        }

        return $price;
    }
}
