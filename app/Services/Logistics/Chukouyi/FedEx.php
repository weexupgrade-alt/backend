<?php

namespace App\Services\Logistics\Chukouyi;

use App\Helper;

/**
 * FedEx
 * @deprecated 出口易不再合作，已经在父类 DirectOrder 中记录了废弃日志
 */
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
        // 用于传入到渠道的额外参数，用于计算渠道额外的价格时需要使用到的额外条件
        $extraParams = [
            'totalVolume' => $this->order->total_volume,
        ];

        if (!isset($params['extra_price_func'])) {
            return parent::extraPrice($params, $withOverResults);
        }

        return call_user_func_array($params['extra_price_func'], [
            $actualWeight,
            $length,
            $width,
            $height,
            $extraParams,
            $withOverResults,
            $this->order->user_id
        ]);
    }
}
