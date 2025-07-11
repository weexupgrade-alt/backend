<?php

/**
 * 渠道配置文件
 * 新增渠道配置文件，需要在这里添加，
 * 例如新增一个渠道，配置文件为channel_us_fedex.php 那么这里需要添加'US_FEDEX' => 'channel_us_fedex',
 * 国家代码_渠道代码 => 渠道配置文件
 */

return [
    'US_USPS' => 'channel_us_usps',
    'US_UPS' => 'channel_us_ups',
    'US_DHL' => 'channel_us_dhl',
    'US_ASENDIA' => 'channel_us_asendia',
    'USER_DEFINED' => 'channels_user_defined',
    'US_FEDEX' => 'channel_us_fedex',
    'US_OSM' => 'channel_us_osm',
    'US_EXP' => 'channel_us_exp',
    'CA_POST' => 'channel_ca_post',
    'CA_UPS' => 'channel_ca_ups',
    'US_UNIUNI' => 'channel_us_uniuni',
];
