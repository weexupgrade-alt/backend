<?php

$watermarkParams = [
    'g' => 'ne',
    'x' => '46',
    'y' => '550'
];

return [
    'ZIPTO_PS' => [
        'name' => 'ZIPTO Parcel Select',
        'chinese_name' => '至美通自营虚拟仓大包',
        'english_name' => 'ZIPTO Parcel Select',
        'api' => 'osm',
        'api_params' => [],
        'vol_weight_parameter' => 7000,
        'weight_limit' => '450-4500',
        'weight_limit_unit' => 'g',
        'zone_table' => 'osm_zone',
        'remote_zone_table' => 'osm_default',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'price_table' => 'zipto_ps',
        'price_table_weight_unit' => 'lb',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'http://osmart.osmworldwide.us/tracking/results?trackingNumbers=',
        'disabled' => true,
    ],
    'ZIPTO_LTWT' => [
        'name' => 'ZIPTO Lightweight Parcel',
        'chinese_name' => '至美通自营虚拟仓小包',
        'english_name' => 'ZIPTO Lightweight Parcel',
        'api' => 'osm',
        'api_params' => [],
        'vol_weight_parameter' => 7000,
        'weight_limit' => '0-450',
        'weight_limit_unit' => 'g',
        'zone_table' => 'osm_zone',
        'remote_zone_table' => 'osm_default',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'price_table' => 'zipto_ltwt',
        'price_table_weight_unit' => 'oz',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'http://osmart.osmworldwide.us/tracking/results?trackingNumbers=',
        'disabled' => true,
    ],
];
