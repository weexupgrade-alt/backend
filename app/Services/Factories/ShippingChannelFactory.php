<?php

namespace App\Services\Factories;

use App\Services\ShippingChannels\FedExGrdChannel;
use App\ShippingChannel;

class ShippingChannelFactory
{
    /**
     * 根据渠道 key 创建相应的渠道对象
     *
     * @param string $channelKey 渠道的标识符
     * @return ShippingChannel|null 返回渠道对象
     */
    public static function create(string|null $channelKey): ?ShippingChannel
    {
        // 根据渠道 key 返回不同的渠道对象
        return match ($channelKey) {
            'FedEx_GRD'                     => new FedExGrdChannel(),
            null                            => null,
            default                         => new ShippingChannel(),
        };
    }
}
