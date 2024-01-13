<?php

// $watermarkParams = [
//     'g' => 'ne',
//     'x' => '46',
//     'y' => '492'
// ];

$watermarkParams = [
    'g' => 'ne',
    'x' => '-5',
    'y' => '120'
];


// $globalWatermarkParams = [
//     'g' => 'ne',
//     'x' => '46',
//     'y' => '882'
// ];

$globalWatermarkParams = [
    'g' => 'ne',
    'x' => '-5',
    'y' => '200'
];


$trackingUrl = 'https://webtrack.dhlglobalmail.com/?trackingnumber=';

return [
    'DHL_EC_EXP' => [
        'name' => 'DHL EC EXP',
        'chinese_name' => 'DHL快速小包（EXP)',
        'english_name' => 'DHL EC EXP',
        'api' => 'dhl',
        'api_params' => [
            'orderedProduct' => 'EXP',
            'sigconPrice' => 3.25,
            'requiredMeta' => ['service'],
        ],
        // 旺季时间段
        'busy_season_time_slot' => [
            'start_at' => date('Y') . '-01-01 00:00:00',
            'end_at' => date('Y') . '-12-31 23:59:59',
        ],
        // 旺季附加费的配置
        'busy_season_price' => [
            'large' => 0,  //超大旺季附加费
            'long_weight' => 0, //超长超重旺季附加费
        ],
        // 旺季住宅地址收费时间段
        'residential_extra_time' => [
            'start_at' => '2022-10-31 00:00:00',
            'end_at' => '2023-01-15 23:59:59',
        ],
        // 旺季住宅地址收费金额
        'residential_extra_price' => 0,
        'weight_limit' => '0-450)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-50)',
        'second_long_side' => '>0',
        'third_long_side' => '>0',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<56000',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<120',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'dhl_ec_zone',
        'price_table' => 'dhl_ec_exp',
        'price_table_weight_unit' => 'g',
        'use_warehouse_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
    ],
    'DHL_EC_EXP_PLUS' => [
        'name' => 'DHL EC EXP PLUS',
        'chinese_name' => 'DHL快速大包（EXP)',
        'english_name' => 'DHL EC EXP PLUS',
        'api' => 'dhl',
        'api_params' => [
            'orderedProduct' => 'EXP',
            'sigconPrice' => 3.25,
            'requiredMeta' => ['service'],
        ],
        // 旺季时间段
        'busy_season_time_slot' => [
            'start_at' => date('Y') . '-01-01 00:00:00',
            'end_at' => date('Y') . '-12-31 23:59:59',
        ],
        // 旺季附加费的配置
        'busy_season_price' => [
            'large' => 0,  //超大旺季附加费
            'long_weight' => 0, //超长超重旺季附加费
        ],
        // 旺季住宅地址收费时间段
        'residential_extra_time' => [
            'start_at' => '2022-10-31 00:00:00',
            'end_at' => '2023-01-15 23:59:59',
        ],
        // 旺季住宅地址收费金额
        'residential_extra_price' => 0,
        'weight_limit' => '450-11250)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-50)',
        'second_long_side' => '>0',
        'third_long_side' => '>0',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<56000',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<120',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'dhl_ec_zone',
        'price_table' => 'dhl_ec_exp_plus',
        'price_table_weight_unit' => 'g',
        'use_warehouse_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
    ],
    'DHL_EC_MAX' => [
        'name' => 'DHL EC MAX',
        'chinese_name' => 'DHL急速大/小包（MAX)',
        'english_name' => 'DHL EC MAX',
        'api' => 'dhl',
        'api_params' => [
            'orderedProduct' => 'MAX',
            'sigconPrice' => 3.25,
            'requiredMeta' => ['service'],
        ],
        // 旺季时间段
        'busy_season_time_slot' => [
            'start_at' => date('Y') . '-01-01 00:00:00',
            'end_at' => date('Y') . '-12-31 23:59:59',
        ],
        // 旺季附加费的配置
        'busy_season_price' => [
            'large' => 0,  //超大旺季附加费
            'long_weight' => 0, //超长超重旺季附加费
        ],
        // 旺季住宅地址收费时间段
        'residential_extra_time' => [
            'start_at' => '2022-10-31 00:00:00',
            'end_at' => '2023-01-15 23:59:59',
        ],
        // 旺季住宅地址收费金额
        'residential_extra_price' => 0,
        'weight_limit' => '0-11250)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-50)',
        'second_long_side' => '>0',
        'third_long_side' => '>0',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<56000',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<120',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'dhl_ec_zone',
        'price_table' => 'dhl_ec_exp_max',
        'price_table_weight_unit' => 'g',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
    ],
    'DHL_GM_PACKET_PLUS' => [
        'name' => 'DHL GM Packet Plus',
        'chinese_name' => 'DHL GM Packet Plus',
        'english_name' => 'DHL GM Packet Plus',
        'api' => 'dhl',
        'api_params' => [
            'orderedProduct' => 'PKT',
            'requiredMeta' => [],
        ],
        // 旺季时间段
        'busy_season_time_slot' => [
            'start_at' => date('Y') . '-01-01 00:00:00',
            'end_at' => date('Y') . '-12-31 23:59:59',
        ],
        // 旺季附加费的配置
        'busy_season_price' => [
            'large' => 0,  //超大旺季附加费
            'long_weight' => 0, //超长超重旺季附加费
        ],
        // 旺季住宅地址收费时间段
        'residential_extra_time' => [
            'start_at' => '2022-10-31 00:00:00',
            'end_at' => '2023-01-15 23:59:59',
        ],
        // 旺季住宅地址收费金额
        'residential_extra_price' => 0,
        'international_channel' => true,
        'weight_limit' => '28.349-1995.806',
        'weight_limit_unit' => 'g',
        'length_limit' => '<59.944',
        'dimension_equation' => 'L+W+H',
        'dimension_limit' => '<89.916',
        'dimension_limit_unit' => 'cm',
        'label_watermark_params' => $globalWatermarkParams,
        'zone_table' => 'dhl_gm_zone',
        'price_table' => 'dhl_gm_packet_plus',
        'price_table_weight_unit' => 'g',
        'tracking_url' => $trackingUrl,
        'disabled' => true,
    ],
    'DHL_GM_Parcel_Priority' => [
        'name' => 'DHL GM Parcel Priority',
        'chinese_name' => 'DHL GM Parcel Priority',
        'english_name' => 'DHL GM Parcel Priority',
        'api' => 'dhl',
        'api_params' => [
            'orderedProduct' => 'PLY',
            'requiredMeta' => [],
        ],
        // 旺季时间段
        'busy_season_time_slot' => [
            'start_at' => date('Y') . '-01-01 00:00:00',
            'end_at' => date('Y') . '-12-31 23:59:59',
        ],
        // 旺季附加费的配置
        'busy_season_price' => [
            'large' => 0,  //超大旺季附加费
            'long_weight' => 0, //超长超重旺季附加费
        ],
        // 旺季住宅地址收费时间段
        'residential_extra_time' => [
            'start_at' => '2022-10-31 00:00:00',
            'end_at' => '2023-01-15 23:59:59',
        ],
        // 旺季住宅地址收费金额
        'residential_extra_price' => 0,
        'international_channel' => true,
        'weight_limit' => '0-19958.064',
        'weight_limit_unit' => 'g',
        'length_limit' => '<106.68',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<200.66',
        'dimension_limit_unit' => 'cm',
        'label_watermark_params' => $globalWatermarkParams,
        'tracking_url' => $trackingUrl,
        'zone_table' => 'dhl_gm_zone',
        'price_table' => 'dhl_gm_parcel_priority',
        'price_table_weight_unit' => 'g',
        'disabled' => true,
    ],
    'DHL_GM_Packet_Priority' => [
        'name' => 'DHL GM Packet Priority',
        'chinese_name' => 'DHL GM Packet Priority',
        'english_name' => 'DHL GM Packet Priority',
        'api' => 'dhl',
        'api_params' => [
            'orderedProduct' => 'PKY',
            'requiredMeta' => [],
        ],
        // 旺季时间段
        'busy_season_time_slot' => [
            'start_at' => date('Y') . '-01-01 00:00:00',
            'end_at' => date('Y') . '-12-31 23:59:59',
        ],
        // 旺季附加费的配置
        'busy_season_price' => [
            'large' => 0,  //超大旺季附加费
            'long_weight' => 0, //超长超重旺季附加费
        ],
        // 旺季住宅地址收费时间段
        'residential_extra_time' => [
            'start_at' => '2022-10-31 00:00:00',
            'end_at' => '2023-01-15 23:59:59',
        ],
        // 旺季住宅地址收费金额
        'residential_extra_price' => 0,
        'international_channel' => true,
        'weight_limit' => '0-1995.806',
        'weight_limit_unit' => 'g',
        'length_limit' => '<59.944',
        'dimension_equation' => 'L+W+H',
        'dimension_limit' => '<89.916',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'dhl_gm_zone',
        'price_table' => 'dhl_gm_packet_priority',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => $globalWatermarkParams,
        'tracking_url' => $trackingUrl,
        'disabled' => true,
    ],
];
