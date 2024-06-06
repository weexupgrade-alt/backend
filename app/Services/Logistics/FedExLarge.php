<?php

namespace App\Services\Logistics;

use App\ShippingChannel;
use App\ShippingOrder;

class FedExLarge extends FedEx
{
    public const CHANNEL_NAME = 'fedex-large';

    /**
     * 计算渠道额外的价格
     * @param bool $withOverResults
     * @return mixed
     * @throws \App\Exceptions\LogicException
     */
    public function extraPrice($params, $withOverResults = false)
    {
        $weight = !empty($this->order->actual_weight) ? $this->order->actual_weight : $this->order->itemsWeight();

        $length = $this->order->length;
        $width = $this->order->width;
        $height = $this->order->height;
        /** @param ShippingChannel $channel */
        $channel = $this->order->getShippingChannel();
        // 用于计算渠道额外的价格时需要使用到的额外条件
        $extraParams = [
            'totalVolume' => $this->order->total_volume,
            'shippingZone' => $channel->getShippingZoneFromOrder($this->order), // 区域在计算运费时已经计算过
        ];

        if (!isset($params['extra_price_func'])) {
            return parent::extraPrice($params, $withOverResults);
        }

        return call_user_func_array($params['extra_price_func'], [
            $weight,
            $length,
            $width,
            $height,
            $extraParams,
            $withOverResults,
            $this->order->user_id
        ]);
    }
}
