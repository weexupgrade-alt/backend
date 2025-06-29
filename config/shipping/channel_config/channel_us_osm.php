<?php

// @codingStandardsIgnoreStart
// $watermarkParams = [
//     'g' => 'ne',
//     'x' => '46',
//     'y' => '550'
// ];
$watermarkParams = [
    'g' => 'ne',
    'x' => '-5',
    'y' => '170'
];

return [
    'ZIPTO_PS' => [
        'name' => 'ZIPTO Parcel Select',
        'chinese_name' => '至美通自营虚拟仓大包',
        'english_name' => 'ZIPTO Parcel Select',
        'api' => 'osm',
        'api_params' => [],
        // 旺季时间段
        'busy_season_time_slot' => [
            'start_at' => date('Y') . '-01-01',
            'end_at' => date('Y') . '-12-31', // 截止日期是计算到了当天最后一毫秒
        ],
        // 旺季附加费的配置
        'busy_season_price' => [
            'large' => 0,  //超大旺季附加费
            'long_weight' => 0, //超长超重旺季附加费
        ],
        // 旺季住宅地址收费时间段
        'residential_extra_time' => [
            'start_at' => '2022-10-31',
            'end_at' => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
        ],
        // 旺季住宅地址收费金额
        'residential_extra_price' => 0,
        'vol_weight_parameter' => 7000,
        'weight_limit' => '450-4500',
        'weight_limit_unit' => 'g',
        'zone_table' => 'osm_zone',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'price_table' => 'zipto_ps',
        'price_table_weight_unit' => 'lb',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'http://osmart.osmworldwide.us/tracking/results?trackingNumbers=',
        'disabled' => true,
        'enabled_parameters' => [
            'api_params',
            'disabled',
            'label_watermark_params',
            'price_table',
            'price_table_weight_unit',
            'tracking_url',
            'use_remote_zone',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ]
    ],
    'ZIPTO_LTWT' => [
        'name' => 'ZIPTO Lightweight Parcel',
        'chinese_name' => '至美通自营虚拟仓小包',
        'english_name' => 'ZIPTO Lightweight Parcel',
        'api' => 'osm',
        'api_params' => [],
        // 旺季时间段
        'busy_season_time_slot' => [
            'start_at' => date('Y') . '-01-01',
            'end_at' => date('Y') . '-12-31', // 截止日期是计算到了当天最后一毫秒
        ],
        // 旺季附加费的配置
        'busy_season_price' => [
            'large' => 0,  //超大旺季附加费
            'long_weight' => 0, //超长超重旺季附加费
        ],
        // 旺季住宅地址收费时间段
        'residential_extra_time' => [
            'start_at' => '2022-10-31',
            'end_at' => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
        ],
        // 旺季住宅地址收费金额
        'residential_extra_price' => 0,
        'vol_weight_parameter' => 7000,
        'weight_limit' => '0-450',
        'weight_limit_unit' => 'g',
        'zone_table' => 'osm_zone',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'price_table' => 'zipto_ltwt',
        'price_table_weight_unit' => 'oz',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'http://osmart.osmworldwide.us/tracking/results?trackingNumbers=',
        'disabled' => true,
        'enabled_parameters' => [
            'api_params',
            'disabled',
            'label_watermark_params',
            'price_table',
            'price_table_weight_unit',
            'tracking_url',
            'use_remote_zone',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ]
    ],
];
// @codingStandardsIgnoreEnd
