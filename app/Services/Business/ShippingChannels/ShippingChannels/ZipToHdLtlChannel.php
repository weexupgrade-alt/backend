<?php

namespace App\Services\Business\ShippingChannels\ShippingChannels;

use App\ShippingChannel;
use App\ShippingOrderInterface;

class ZipToHdLtlChannel extends ShippingChannel
{
    protected $attributes;
    public string $country = 'US'; // 默认国家为美国
    public string $key = 'ZIPTO_HD_LTL';
    public string $class = 'US_EXP';
    protected string $name = 'ZIPTO HD LTL';
    // @codingStandardsIgnoreLine
    protected string $chinese_name = '至美通住宅地址卡车';
    protected string $english_name = 'ZIPTO HD LTL';
    protected string $api = 'void';
    protected string $price_table = 'zipto_ltl';
    protected string $zone_table = 'zipto_ltl_zone';

    public function applyConfig(array $attributes): void
    {
        // 将配置应用到渠道
        $this->attributes = $attributes;
    }
}
