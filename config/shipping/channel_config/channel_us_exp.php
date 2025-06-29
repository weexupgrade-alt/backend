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
    'y' => '130'
];

return [
    'ZIPTO_EXP' => [
        'name' => 'ZIPTO EXP',
        'chinese_name' => '至美通快速小包（EXP)',
        'english_name' => 'ZIPTO EXP',
        'api' => 'zipto_exp',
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
        'weight_limit' => '0-450)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-54)',
        'second_long_side' => '0-42)',
        'third_long_side' => '0-35)',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<55000',
        'dimension_limit_unit' => 'cm',
        'price_table' => 'zipto_exp',
        'price_table_weight_unit' => 'g',
        'vol_weight_parameter' => null,
        'zone_table' => 'osm_zone',
        'use_remote_zone' => 'true',
        'remote_extra_table' => 'osm_zone',
        'remote_extra_price' => [
            'default' => 1.25,
        ],
        'use_warehouse_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'http://osmart.osmworldwide.us/tracking/results?trackingNumbers=',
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
            'volume_equation',
            'volume_limit',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ],
    ],
    'ZIPTO_EXP_PLUS' => [
        'name' => 'ZIPTO EXP PLUS',
        'chinese_name' => '至美通快速大包（EXP)',
        'english_name' => 'ZIPTO EXP PLUS',
        'api' => 'zipto_exp',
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
        'weight_limit' => '450-11250)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-54)',
        'second_long_side' => '0-42)',
        'third_long_side' => '0-35)',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<55000',
        'dimension_limit_unit' => 'cm',
        'price_table' => 'zipto_exp_plus',
        'price_table_weight_unit' => 'g',
        'vol_weight_parameter' => 6000,
        'zone_table' => 'osm_zone',
        'use_remote_zone' => 'true',
        'remote_extra_table' => 'osm_zone',
        'remote_extra_price' => [
            'default' => 1.25,
        ],
        'use_warehouse_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'http://osmart.osmworldwide.us/tracking/results?trackingNumbers=',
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
        ]
    ],
    'ZIPTO_EXP_PLUS_SP' => [
        'name' => 'ZIPTO EXP PLUS SP',
        'chinese_name' => '至美通自营指定大包',
        'english_name' => 'ZIPTO EXP PLUS SP',
        'api' => 'zipto_exp',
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
        'weight_limit' => '900-3150',
        'weight_limit_unit' => 'g',
        'length_limit' => '<152.4',
        'vol_weight_parameter' => 7000,
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<533.4',
        'dimension_limit_unit' => 'cm',
        'price_table' => 'zipto_exp_plus_sp',
        'price_table_weight_unit' => 'g',
        'zone_table' => 'osm_zone',
        'use_remote_zone' => 'true',
        'use_warehouse_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'http://osmart.osmworldwide.us/tracking/results?trackingNumbers=',
        'disabled' => true,
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'disabled',
            'label_watermark_params',
            'length_limit',
            'price_table',
            'price_table_weight_unit',
            'tracking_url',
            'use_remote_zone',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ],
    ],
    'ZIPTO_HD_LTL' => [
        'name' => 'ZIPTO HD LTL',
        'chinese_name' => '至美通住宅地址卡车',
        'english_name' => 'ZIPTO HD LTL',
        'api' => 'void',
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
        'vol_weight_parameter' => 6600, // 体积重=长*宽*高/6700，实重与体积重取大值
        'fule_rate' => 0.356,
        'price_table' => 'zipto_ltl',
        'price_table_weight_unit' => 'kg',
        'zone_table' => 'zipto_ltl_zone',
        'use_warehouse_zone' => 'true',
        'use_price_unit' => true, // 价格表每个区间的价格都是单价，需要乘以克数
        'lowest_price' => [
            'z1' => 123.07,
            'z2' => 128.09,
            'z3' => 131.86,
            'z4' => 135.63,
            'z5' => 138.14,
            'z6' => 139.40
        ], // 价格表每个区间计算出的价格小于最低价，则使用最低价
        'charge_packing' => 15, // 包材费固定 $15
        // TODO 2024年修报价，此处服务费改到附加费中
        'charge_service' => [
            'postal_code' => [
                // 纽约城区政府附加费
                '10000-10499' => 75,
                // 纽约城区政府附加费
                '11000-11999' => 75,
            ],
            'longest_side' => [ // 单位厘米
                '(243-304' => 100, // 最长边大于243cm，小于等于304cm，多收服务费 $100
                '(304-487' => 150,
                '(487-609' => 200,
                '(609-99999' => 350,
            ],
        ], // 服务费
        'remote_extra_price_type' => 'by_weight', //偏远地区附加费类型 by_weight 按重量 with_fixed 按固定值
        'remote_extra_table' => 'exp_zone',
        'remote_extra_price' => [ //偏远地区附加费
            'zonea' => [
                'per_kg' => 0.38, //每kg附加费
                'min_price' => 50, //最小附加费金额
            ],
            'zoneb' => [
                'per_kg' => 0.55,
                'min_price' => 75,
            ],
        ],
        'province_extra_price' => [ //特定发件或收件省/州附加运费
            'shipTo' => [
                'CA' => 18,
            ],
            'shipFrom' => [
                'CA' => 18,
            ]
        ],
        'enabled_parameters' => [
            'api_params',
            'charge_packing',
            'charge_service',
            'fule_rate',
            'lowest_price',
            'price_table',
            'price_table_weight_unit',
            'province_extra_price',
            'remote_extra_price',
            'remote_extra_price_type',
            'remote_extra_table',
            'use_price_unit',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'zone_table',
        ]
    ],
    'ZIPTO_USPS' => [
        'name' => 'ZIPTO USPS',
        'chinese_name' => '至美通邮政专线',
        'english_name' => 'ZIPTO Post Special Service',
        'api' => 'kcl_usps',
        'api_params' => [
            'Service' => [
                'Code' => [
                    ['eVS PriorityMail'], // >=455g
                    ['eVS FirstClass'] // <455g
                ]
            ],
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
        'weight_limit' => '0-2267.96',
        'weight_limit_unit' => 'g',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<274.32',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'usps_zone',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'price_table' => 'zipto_usps',
        'price_table_weight_unit' => 'oz',
        'label_watermark_params' => $watermarkParams,
        'disabled' => true,
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'disabled',
            'label_watermark_params',
            'price_table',
            'price_table_weight_unit',
            'use_remote_zone',
            'use_warehouse_zone',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ]
    ],
];
// @codingStandardsIgnoreEnd
