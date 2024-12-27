<?php

namespace App\Services\ShippingChannels;

use App\ShippingChannel;

class ZipToExpPlusChannel extends ShippingChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        // 物流查询公司
        $attributes['tracking_query_company'] = 'osm';
        // 是否可以转换渠道
        $attributes['can_transform_package'] = true;
        // 是否 osm 渠道
        $attributes['osm_channel'] = true;
        // osm 是否需要合规
        $attributes['osm_need_compliance'] = true;

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }
}
