<?php

namespace App\Services\Logistics\Chukouyi;

use App\Helper;

class FedEx extends DirectOrder
{
    protected static $accessTokenKey = 'fedex_access_token';
    protected static $refreshTokenKey = 'fedex_refresh_token';

    protected static $shippingChannelKey = 'FedEx_GRD';
    protected static $shippingChannelName = 'fedex';

    protected function getLocation()
    {
        return "ON";
    }

    public function setBillThirdPartyInApi($key = null)
    {
    }

    /**
     * 计算渠道额外的价格
     * @param bool $withOverResults
     * @return mixed
     * @throws \App\Exceptions\LogicException
     */
    public function extraPrice($params, $withOverResults = false)
    {
        $actualWeight = !empty($this->order->actual_weight) ? $this->order->actual_weight : $this->order->itemsWeight();

        $length = $this->order->length;
        $width = $this->order->width;
        $height = $this->order->height;
        $totalVolume = $this->order->total_volume;

        if (!isset($params['extra_price_func'])) {
            return parent::extraPrice($params, $withOverResults);
        }

        return call_user_func_array($params['extra_price_func'], [
            $actualWeight,
            $length,
            $width,
            $height,
            $totalVolume,
            $withOverResults,
            $this->order->user_id
        ]);
    }
}
