<?php

namespace App\Services\Logistics;

use App\WeightConverter;
use App\DimensionWithUnit;

class FedEx extends Chukouyi\DirectOrder
{
    protected static $accessTokenKey = 'fedex_access_token';
    protected static $refreshTokenKey = 'fedex_refresh_token';

    protected static $shippingChannelKey = 'FedEx';
    protected static $shippingChannelName = 'fedex';

    protected function getLocation()
    {
        return "ON";
    }

    /**
     * 计算渠道额外的价格
     * @return int
     */
    public function extraPrice(): int
    {
        $price = 0;

        $weight = (new WeightConverter($this->order->weight, 'g'))->getWeightInUnit('lb');

        $length =  DimensionWithUnit::dimensionInUnit($this->order->length, 'cm');
        $width =  DimensionWithUnit::dimensionInUnit($this->order->width, 'cm');
        $height =  DimensionWithUnit::dimensionInUnit($this->order->height, 'cm');

        $calcLength = $length + ($width + $height) * 2;

        $overlength = $calcLength > 330 && $calcLength <= 419;
        $overlengthWeight = $overlength ? 90 : 0;
        $volumeWeight = $length * $width * $height / 7000;
        $calcWeight = max($weight, $volumeWeight, $overlengthWeight);

        $lengthArr = [$length, $width, $height];
        rsort($lengthArr);

        if ($overlength) {
            $price += 55;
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
