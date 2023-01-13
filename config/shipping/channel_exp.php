<?php

$watermarkParams = [
    'g' => 'ne',
    'x' => '46',
    'y' => '550'
];

return [
    'ZIPTO_EXP' => [
        'name' => 'ZIPTO EXP',
        'chinese_name' => '至美通自营小包',
        'english_name' => 'ZIPTO EXP',
        'api' => 'zipto_exp',
        'api_params' => [
            'extra_price_func' => function ($weight, $length, $width, $height, $withOverResults = false, $userId = null) {
                $priceList = [0];

                $volume = $length * $width * $height;
                // 体积>6500CM³，加收$1附加费
                if ($volume > 6500) {
                    $priceList[] = 1;
                }

                $price = max($priceList);

                if ($withOverResults) {
                    return [
                        "extra_price" => $price,
                        "over_volume" => $volume,
                        "meta" => [
                            'weight' => $weight,
                            'length' => $length,
                            'width' => $width,
                            'height' => $height,
                        ],
                    ];
                }

                return $price;
            },
        ],
        'weight_limit' => '0-450)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-50)',
        'second_long_side' => '0-40)',
        'third_long_side' => '0-40)',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<56000',
        'dimension_limit_unit' => 'cm',
        'price_table' => 'zipto_exp',
        'price_table_weight_unit' => 'g',
        'zone_table' => 'osm_zone',
        'use_remote_zone' => 'true',
        'use_warehouse_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'http://osmart.osmworldwide.us/tracking/results?trackingNumbers=',
    ],
    'ZIPTO_EXP_PLUS' => [
        'name' => 'ZIPTO EXP PLUS',
        'chinese_name' => '至美通自营大包',
        'english_name' => 'ZIPTO EXP PLUS',
        'api' => 'zipto_exp',
        'api_params' => [],
        'weight_limit' => '450-6750)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-50)',
        'second_long_side' => '0-40)',
        'third_long_side' => '0-40)',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<56000',
        'dimension_limit_unit' => 'cm',
        'price_table' => 'zipto_exp_plus',
        'price_table_weight_unit' => 'g',
        'vol_weight_parameter' => 6000,
        'zone_table' => 'osm_zone',
        'use_remote_zone' => 'true',
        'use_warehouse_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'http://osmart.osmworldwide.us/tracking/results?trackingNumbers=',
    ],
    'ZIPTO_EXP_PLUS_SP' => [
        'name' => 'ZIPTO EXP PLUS SP',
        'chinese_name' => '至美通自营指定大包',
        'english_name' => 'ZIPTO EXP PLUS SP',
        'api' => 'zipto_exp',
        'api_params' => [],
        'weight_limit' => '900-3150',
        'weight_limit_unit' => 'g',
        'length_limit' => '<60',
        'vol_weight_parameter' => 7000,
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<210',
        'dimension_limit_unit' => 'in',
        'price_table' => 'zipto_exp_plus_sp',
        'price_table_weight_unit' => 'g',
        'zone_table' => 'osm_zone',
        'use_remote_zone' => 'true',
        'use_warehouse_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'http://osmart.osmworldwide.us/tracking/results?trackingNumbers=',
        'disabled' => true,
    ],
    'ZIPTO_LTL_DELIVERY' => [
        'name' => 'ZIPTO LTL Delivery',
        'chinese_name' => '至美通自营小卡车',
        'english_name' => 'ZIPTO LTL Delivery',
        'api' => 'void',
        'api_params' => [],
        'vol_weight_parameter' => 6700, // 体积重=长*宽*高/6700，实重与体积重取大值
        'fule_rate' => 0.506,
        'price_table' => 'zipto_ltl',
        'price_table_weight_unit' => 'lb',
        'zone_table' => 'zipto_ltl_zone',
        'use_warehouse_zone' => 'true',
        'use_price_unit' => true, // 价格表每个区间的价格都是单价，需要乘以克数
        'lowest_price' => [
            'z1' => 117.21,
            'z2' => 121.99,
            'z3' => 125.58,
            'z4' => 129.17,
            'z5' => 131.56,
            'z6' => 132.76
        ], // 价格表每个区间计算出的价格小于最低价，则使用最低价
        'charge_packing' => 15, // 包材费固定 $15
        'charge_service' => [
            'postal_code' => [
                '10000-10499' => 75, // 满足邮编范围，多收服务费 $75
                '11000-11499' => 75, // 满足邮编范围，多收服务费 $75
            ],
            'longest_side' => [ // 单位厘米
                '304.8-607.6' => 100, // 最长边大于等于304.8cm，小于609.6cm，多收服务费 $100
                '607.6-1016' => 250, // 最长边大于等于609.6cm，小于1016cm，多收服务费 $250
            ],
        ], // 服务费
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
        'weight_limit' => '0-80',
        'weight_limit_unit' => 'oz',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<108',
        'dimension_limit_unit' => 'in',
        'zone_table' => 'usps_zone',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'price_table' => 'zipto_usps',
        'price_table_weight_unit' => 'oz',
        'label_watermark_params' => $watermarkParams,
        'disabled' => true,
    ],
];
