<?php

// @codingStandardsIgnoreStart
// $watermarkParams = [
//     'g' => 'nw',
//     'x' => '46',
//     'y' => '930'
// ];
$watermarkParams = [
    'g' => 'sw',
    'x' => '5',
    'y' => '190'
];

return [
    'FedEx_GRD' => [
        'name' => 'FedEx GROUND SMALL',
        'chinese_name' => 'FedEx 地面服务 小货',
        'english_name' => 'FedEx GROUND Small',
        'api' => 'fedex', // 默认使用官方接口
        'api_params' => [
            'Service' => [
                'Code' => 'ULC',
            ],
            // 自有FedEx渠道，支持签名费
            'sigconPrice' => 6,
            'requiredMeta' => ['service'],
            'switch' => [
                [
                    'class' => ['App\BulkOutboundOrder', 'App\OutboundOrder'],
                    'users' => ['*'],
                    // 随机返回接口；random随机；percent百分比概率
                    'rule' => 'percent',
                    'api' => [100 => 'fedex', 0 => 'ck1_fedex'],
                ],
            ],
        ],
        'weight_limit' => '0-67500)',
        'weight_limit_unit' => 'g',
        'length_limit' => '<274',
        'width_limit' => '<274',
        'height_limit' => '<274',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<419',
        'dimension_limit_unit' => 'cm',
        'vol_weight_parameter' => 7000,
        'zone_table' => 'fedex_zone',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'remote_extra_table' => 'fedex_zone',
        'remote_extra_price' => [
            'zonea' => 6.5,
            'zoneb' => 8.5,
            'mountainous' => 16,
        ],
        // 旺季时间段
        // 2024-11-20 旺季附加费截止到 2025-01-19
        // https://github.com/zipto/backend-app/issues/3401
        'busy_season_time_slot' => [
            'start_at' => '2024-01-01',
            'end_at' => '2025-01-19', // 截止日期是计算到了当天最后一毫秒
        ],
        // 旺季附加费的配置
        'busy_season_price' => [
            // 时间必须完全衔接，注意 >= 和 <
            'stages' => [
                [
                    // 2024-09-30 ~ 2024-11-24
                    '>=' => '2024-09-30 00:00:00',
                    '<' => '2024-11-25 00:00:00',
                    'large' => 99.71,  //超大旺季附加费
                    'long_weight' => 9.15, //超长超重旺季附加费
                ],
                [
                    // 2024-11-25 ~ 2024-12-29
                    '>=' => '2024-11-25 00:00:00',
                    '<' => '2024-12-30 00:00:00',
                    'large' => 118,  //超大旺季附加费
                    'long_weight' => 11.8, //超长超重旺季附加费
                ],
                [
                    // 2024-12-29 ~ 2025-01-19
                    '>=' => '2024-12-30 00:00:00',
                    '<' => '2025-01-20 00:00:00',
                    'large' => 99.71,  //超大旺季附加费
                    'long_weight' => 9.15, //超长超重旺季附加费
                ],
            ],
            // 如stages的时间皆未命中，则取此处的金额
            'large' => 99.71,  //超大旺季附加费
            'long_weight' => 9.15, //超长超重旺季附加费
        ],
        // 旺季住宅地址收费时间段
        'residential_extra_time' => [
            'start_at' => '2022-10-31',
            'end_at' => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
        ],
        // 旺季住宅地址收费金额
        'residential_extra_price' => 2.2,
        'price_table' => 'fedex_ground',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'https://www.fedex.com/apps/fedextrack/index.html?tracknumbers=',
        'disabled' => true,
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'disabled',
            'height_limit',
            'label_watermark_params',
            'length_limit',
            'price_table',
            'price_table_weight_unit',
            'remote_extra_price',
            'remote_extra_table',
            'tracking_url',
            'use_remote_zone',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'weight_limit',
            'weight_limit_unit',
            'width_limit',
            'zone_table',
        ]
    ],
    'FedEx_GRD_LARGE' => [
        'name' => 'FedEx GROUND LARGE',
        'chinese_name' => 'FedEx 地面服务 大货',
        'english_name' => 'FedEx GROUND Large',
        'api' => 'fedex_large',
        'api_params' => [
            'Service' => [
                'Code' => 'ULC',
            ],
            // 自有FedEx渠道，支持签名费
            'sigconPrice' => 5,
            'requiredMeta' => ['service'],
            'switch' => [],
        ],
        'weight_limit' => '0-67500)',
        'weight_limit_unit' => 'g',
        'length_limit' => '<272',
        'width_limit' => '<272',
        'height_limit' => '<272',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<=407',
        'dimension_limit_unit' => 'cm',
        'vol_weight_parameter' => 8000,
        'zone_table' => 'fedex_zone',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'remote_extra_table' => 'fedex_zone',
        'remote_extra_price' => [
            'zonea' => 3.5,
            'zoneb' => 4,
            'mountainous' => 18,
        ],
        // 旺季时间段
        // 2024-11-20 旺季附加费截止到 2025-01-19
        // https://github.com/zipto/backend-app/issues/3401
        'busy_season_time_slot' => [
            'start_at' => '2024-01-01',
            'end_at' => '2025-01-19', // 截止日期是计算到了当天最后一毫秒
        ],
        // 旺季附加费的配置
        'busy_season_price' => [
            // 时间必须完全衔接，注意 >= 和 <
            'stages' => [
                [
                    // 2024-09-30 ~ 2024-11-24
                    '>=' => '2024-09-30 00:00:00',
                    '<' => '2024-11-25 00:00:00',
                    'large' => 50,  //超大旺季附加费
                    'long_weight' => 4.6, //超长超重旺季附加费
                ],
                [
                    // 2024-11-25 ~ 2024-12-29
                    '>=' => '2024-11-25 00:00:00',
                    '<' => '2024-12-30 00:00:00',
                    'large' => 59,  //超大旺季附加费
                    'long_weight' => 5.9, //超长超重旺季附加费
                ],
                [
                    // 2024-12-29 ~ 2025-01-19
                    '>=' => '2024-12-30 00:00:00',
                    '<' => '2025-01-20 00:00:00',
                    'large' => 50,  //超大旺季附加费
                    'long_weight' => 4.6, //超长超重旺季附加费
                ],
            ],
            // 如stages的时间皆未命中，则取此处的金额
            'large' => 50,  //超大旺季附加费
            'long_weight' => 4.6, //超长超重旺季附加费
        ],
        // 旺季住宅地址收费时间段
        'residential_extra_time' => [
            'start_at' => '2022-10-31',
            'end_at' => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
        ],
        // 旺季住宅地址收费金额
        'residential_extra_price' => 0.6,
        'price_table' => 'fedex_ground_large',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'https://www.fedex.com/apps/fedextrack/index.html?tracknumbers=',
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'height_limit',
            'label_watermark_params',
            'length_limit',
            'price_table',
            'price_table_weight_unit',
            'remote_extra_price',
            'remote_extra_table',
            'tracking_url',
            'use_remote_zone',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'weight_limit',
            'weight_limit_unit',
            'width_limit',
            'zone_table',
        ]
    ]
];
// @codingStandardsIgnoreEnd
