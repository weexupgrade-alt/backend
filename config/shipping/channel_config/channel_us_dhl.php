<?php

// @codingStandardsIgnoreStart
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


//$globalWatermarkParams = [
//    'g' => 'ne',
//    'x' => '46',
//    'y' => '882'
//];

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
        'weight_limit' => '0-450)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-54)',
        'second_long_side' => '0-42)',
        'third_long_side' => '0-35)',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<55000',
        'dimension_limit_unit' => 'cm',
        'vol_weight_parameter' => null,
        'zone_table' => 'dhl_ec_zone',
        'price_table' => 'dhl_ec_exp',
        'price_table_weight_unit' => 'g',
        'remote_extra_table' => 'dhl_zone',
        'remote_extra_price' => [
            'default' => 1.75,
        ],
        'use_warehouse_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
        'enabled_parameters' => [
            'api_params',
            'dimension_limit_unit',
            'label_watermark_params',
            'longest_side',
            'price_table',
            'price_table_weight_unit',
            'remote_extra_price',
            'remote_extra_table',
            'second_long_side',
            'third_long_side',
            'tracking_url',
            'use_warehouse_zone',
            'volume_equation',
            'volume_limit',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ],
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
        'weight_limit' => '450-11250)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-54)',
        'second_long_side' => '0-42)',
        'third_long_side' => '0-35)',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<55000',
        'dimension_limit_unit' => 'cm',
        'vol_weight_parameter' => 6000,
        'zone_table' => 'dhl_ec_zone',
        'price_table' => 'dhl_ec_exp_plus',
        'price_table_weight_unit' => 'g',
        'remote_extra_table' => 'dhl_zone',
        'remote_extra_price' => [
            'default' => 1.75,
        ],
        'use_warehouse_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
        'enabled_parameters' => [
            'api_params',
            'dimension_limit_unit',
            'label_watermark_params',
            'longest_side',
            'price_table',
            'price_table_weight_unit',
            'remote_extra_price',
            'remote_extra_table',
            'second_long_side',
            'third_long_side',
            'tracking_url',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'volume_equation',
            'volume_limit',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ],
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
        'weight_limit' => '0-11250)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-54)',
        'second_long_side' => '0-42)',
        'third_long_side' => '0-35)',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<55000',
        'dimension_limit_unit' => 'cm',
        'vol_weight_parameter' => 6000,
        'zone_table' => 'dhl_ec_zone',
        'price_table' => 'dhl_ec_exp_max',
        'price_table_weight_unit' => 'g',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'remote_extra_table' => 'dhl_zone',
        'remote_extra_price' => [
            'default' => 1.75,
        ],
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
        'enabled_parameters' => [
            'api_params',
            'dimension_limit_unit',
            'label_watermark_params',
            'longest_side',
            'price_table',
            'price_table_weight_unit',
            'remote_extra_price',
            'remote_extra_table',
            'second_long_side',
            'third_long_side',
            'tracking_url',
            'use_remote_zone',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'volume_equation',
            'volume_limit',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ],
    ],

    'DHL_PARCEL_INT_DIRECT_PLT' => [
        'name' => 'DHL PARCEL INT DIRECT PLT',
        'chinese_name' => 'DHL PARCEL INT DIRECT PLT',
        'english_name' => 'DHL PARCEL INT DIRECT PLT',
        'international_channel' => true,
        'api' => 'dhl',
        'api_params' => [
            'orderedProduct' => 'PLT',
            'requiredMeta' => [],
        ],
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
        'weight_limit' => '0-18900)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-100)',

        'dimension_equation' => 'L+(W+H)*2',
        'dimension_limit' => '<=200',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'dhl_parcel_int_direct_plt_zone',
        'price_table' => 'dhl_parcel_int_direct_plt',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => $globalWatermarkParams,
        'tracking_url' => $trackingUrl,
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'international_channel',
            'label_watermark_params',
            'longest_side',
            'price_table',
            'price_table_weight_unit',
            'tracking_url',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ]
    ],

    'DHL_PARCEL_INT_STANDARD_PLY' => [
        'name' => 'DHL PARCEL INT STANDARD PLY',
        'chinese_name' => 'DHL PARCEL INT STANDARD PLY',
        'english_name' => 'DHL PARCEL INT STANDARD PLY',
        'international_channel' => true,
        'api' => 'dhl',
        'api_params' => [
            'orderedProduct' => 'PLY',
            'requiredMeta' => [],
        ],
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
        'weight_limit' => '0-18900)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-115)',
        'second_long_side' => '0-55)',
        'third_long_side' => '0-55)',
        'dimension_equation' => 'L+(W+H)*2',
        'dimension_limit' => '<=290',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'dhl_parcel_int_standard_ply_zone',
        'price_table' => 'dhl_parcel_int_standard_ply',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => $globalWatermarkParams,
        'tracking_url' => $trackingUrl,
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'international_channel',
            'label_watermark_params',
            'longest_side',
            'price_table',
            'price_table_weight_unit',
            'second_long_side',
            'third_long_side',
            'tracking_url',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ]
    ],

    'DHL_PACKET_INT_PKY' => [
        'name' => 'DHL_PACKET_INT_PKY',
        'chinese_name' => 'DHL_PACKET_INT_PKY',
        'english_name' => 'DHL_PACKET_INT_PKY',
        'international_channel' => true,
        'api' => 'dhl',
        'api_params' => [
            'orderedProduct' => 'PKY',
            'requiredMeta' => [],
        ],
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
        'weight_limit' => '0-1980)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-55)',
        'second_long_side' => '0-55)',
        'third_long_side' => '0-55)',
        'dimension_equation' => 'L+W+H',
        'dimension_limit' => '<=85',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'dhl_parcel_int_pky_zone',
        'price_table' => 'dhl_parcel_int_pky',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => $globalWatermarkParams,
        'tracking_url' => $trackingUrl,
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'international_channel',
            'label_watermark_params',
            'longest_side',
            'price_table',
            'price_table_weight_unit',
            'second_long_side',
            'third_long_side',
            'tracking_url',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ]
    ]
];
// @codingStandardsIgnoreEnd
