<?php

// @codingStandardsIgnoreStart
$trackingUrl = 'https://wwwapps.ups.com/tracking/tracking.cgi?tracknum=';

$watermarkParams = [
    'g' => 'sw',
    'x' => '5',
    'y' => '25'
];

return [
    'UPS_GRD' => [
        'name' => 'UPS Ground',
        'chinese_name' => 'UPS 地面服务',
        'english_name' => 'UPS Ground',
        'api' => 'ups',
        'api_params' => [
            'Service' => [
                'Code' => '03',
                'ReturnLabelType' => 'RETURN_ORDER',
            ],
            //  超长附加费、超重附加费、超大件附加费 计算, 注意：此处传入的 $weight 为 g
            'extra_price_func' => function ($weight, $length, $width, $height, $extraParams, $withOverResults = false, $userId = null) {
                $OVER_LONG_PRICE = 14; // 超长附加费
                $OVER_WEIGHT_PRICE = 19; // 超重附加费
                $OVER_LARGE_PRICE = 91; // 超大件附加费

                // 几个附加费，初始化为0
                $priceList = [
                    'over_long_price' => 0,
                    'over_weight_price' => 0,
                    'over_large_price' => 0,
                ];

                $lengthArr = [$length, $width, $height];
                rsort($lengthArr);

                $calcLength = $length + ($width + $height) * 2;

                $overlength = $calcLength > 330 && $calcLength <= 419;
                $overlength2 = $calcLength >= 266 && $calcLength <= 330;
                // 90lb = 40500g
                $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 40500 : 0;

                $calcWeight = max($weight, $overlengthWeight);
                // 50lb = 22500g
                $overWeight = $calcWeight > 22500;

                // 超长附加费
                if (($lengthArr[0] >= 121 && $lengthArr[0] <= 243) || $lengthArr[1] > 76 || $overlength2) {
                    $priceList['over_long_price'] = $OVER_LONG_PRICE;
                }

                // 超重附加费
                if ($overWeight) {
                    $priceList['over_weight_price'] = $OVER_WEIGHT_PRICE;
                }

                // 超大件附加费；
                if ($overlength || $lengthArr[0] > 243) {
                    $priceList['over_large_price'] = $OVER_LARGE_PRICE;
                }

                // 取得 $priceList 里的最大值，同时把不是最大值的置为 0
                $price = max($priceList);
                foreach ($priceList as $key => $value) {
                    if ($value != $price) {
                        $priceList[$key] = 0;
                    }
                }

                if ($withOverResults) {
                    return array_merge([
                        "extra_price" => $price,
                        "over_long_weight" => $overlengthWeight,
                        "over_long" => ($overlength || $overlength2 || $lengthArr[0] > 121 || $lengthArr[1] > 76),
                        "over_weight" => $overWeight,
                        "meta" => [
                            'weight' => $weight,
                            'calc_weight' => $calcWeight,
                            'length' => $length,
                            'width' => $width,
                            'height' => $height,
                            'calc_length' => $calcLength,
                        ],
                    ], $priceList);
                }
                return $price;
            },
            'sigconPrice' => 6.5,
            'requiredMeta' => ['service'],
        ],
        'vol_weight_parameter' => 7000,
        'zone_table' => 'ups_ground',
        'use_warehouse_zone' => 'true',
        // 'use_remote_zone' => 'true',
        // 'remote_zone_table' => 'ups_ground',
        'price_table' => 'ups_ground',
        'price_table_weight_unit' => 'g',
        'weight_limit' => '0-67500)',
        'weight_limit_unit' => 'g',
        'remote_extra_table' => 'ups_zone',
        'remote_extra_price' => [
            'zonea' => 6,
            'zoneb' => 7,
            'mountainous' => 14.5,
            'alaska' => 40.5,
            'hawaii' => 17.5,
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
                    'large' => 100,  //超大旺季附加费
                    'long_weight' => 9.15, //超长超重旺季附加费
                ],
                [
                    // 2024-11-25 ~ 2024-12-29
                    '>=' => '2024-11-25 00:00:00',
                    '<' => '2024-12-30 00:00:00',
                    'large' => 117,  //超大旺季附加费
                    'long_weight' => 11.74, //超长超重旺季附加费
                ],
                [
                    // 2024-12-29 ~ 2025-01-19
                    '>=' => '2024-12-30 00:00:00',
                    '<' => '2025-01-20 00:00:00',
                    'large' => 100,  //超大旺季附加费
                    'long_weight' => 9.15, //超长超重旺季附加费
                ],
            ],
            // 如stages的时间皆未命中，则取此处的金额
            'large' => 100,  //超大旺季附加费
            'long_weight' => 9.15, //超长超重旺季附加费
        ],
        // 旺季住宅地址收费时间段
        'residential_extra_time' => [
            'start_at' => '2022-10-31',
            'end_at' => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
        ],
        // 旺季住宅地址收费金额
        'residential_extra_price' => 2.2,
        'label_image_params' => [
            'rotate' => '90'
        ],
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
        'outbound_channel' => true,
        'return_channel' => true,
        'enabled_parameters' => [
            'api_params',
            'label_image_params',
            'label_watermark_params',
            'outbound_channel',
            'price_table',
            'price_table_weight_unit',
            'remote_extra_price',
            'remote_extra_table',
            'return_channel',
            'tracking_url',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ],
    ],
    'UPS_2_DAY_AIR' => [
        'name' => 'UPS 2 DAY AIR',
        'chinese_name' => 'UPS 两日达服务',
        'english_name' => 'UPS 2 DAY AIR',
        'api' => 'ups',
        'api_params' => [
            'Service' => [
                'Code' => '02',
            ],
            'extra_price_func' => function ($weight, $length, $width, $height, $extraParams, $withOverResults = false, $userId = null) {
                $OVER_LONG_PRICE = 18; // 超长附加费
                $OVER_WEIGHT_PRICE = 22.5; // 超重附加费
                $OVER_LARGE_PRICE = 95; // 超大件附加费

                // 几个附加费，初始化为0
                $priceList = [
                    'over_long_price' => 0,
                    'over_weight_price' => 0,
                    'over_large_price' => 0,
                ];

                $lengthArr = [$length, $width, $height];
                rsort($lengthArr);

                $calcLength = $length + ($width + $height) * 2;

                $overlength = $calcLength > 330 && $calcLength <= 419;
                $overlength2 = $calcLength >= 266 && $calcLength <= 330;
                // 90lb = 40500g
                $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 40500 : 0;

                $calcWeight = max($weight, $overlengthWeight);
                // 50lb = 22500g
                $overWeight = $calcWeight > 22500;

                // 超长附加费
                if (($lengthArr[0] >= 121 && $lengthArr[0] <= 243) || $lengthArr[1] > 76 || $overlength2) {
                    $priceList['over_long_price'] = $OVER_LONG_PRICE;
                }

                // 超重附加费
                if ($overWeight) {
                    $priceList['over_weight_price'] = $OVER_WEIGHT_PRICE;
                }

                // 超大件附加费；
                if ($overlength || $lengthArr[0] > 243) {
                    $priceList['over_large_price'] = $OVER_LARGE_PRICE;
                }

                // 取得 $priceList 里的最大值，同时把不是最大值的置为 0
                $price = max($priceList);
                foreach ($priceList as $key => $value) {
                    if ($value != $price) {
                        $priceList[$key] = 0;
                    }
                }

                if ($withOverResults) {
                    return array_merge([
                        "extra_price" => $price,
                        "over_long_weight" => $overlengthWeight,
                        "over_long" => ($overlength || $overlength2 || $lengthArr[0] > 121 || $lengthArr[1] > 76),
                        "over_weight" => $overWeight,
                        "meta" => [
                            'weight' => $weight,
                            'calc_weight' => $calcWeight,
                            'length' => $length,
                            'width' => $width,
                            'height' => $height,
                            'calc_length' => $calcLength,
                        ],
                    ], $priceList);
                }
                return $price;
            },
            'sigconPrice' => 6,
            'requiredMeta' => ['service'],
        ],
        'vol_weight_parameter' => 5000,
        'zone_table' => 'ups_ground',
        'use_warehouse_zone' => 'true',
        // 'use_remote_zone' => 'true',
        // 'remote_zone_table' => 'ups_ground',
        // 旺季时间段
        'busy_season_time_slot' => [
            'start_at' => '2024-01-01',
            'end_at' => '2024-01-13', // 截止日期是计算到了当天最后一毫秒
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
        'residential_extra_price' => 2.2,
        'price_table' => 'ups_2nd',
        'price_table_weight_unit' => 'g',
        'weight_limit' => '0-67500',
        'weight_limit_unit' => 'g',
        'remote_extra_table' => 'ups_zone',
        'remote_extra_price' => [
            'zonea' => 5.5,
            'zoneb' => 6.5,
            'mountainous' => 13.5,
            'alaska' => 38,
            'hawaii' => 16.5,
        ],
        'label_image_params' => [
            'rotate' => '90'
        ],
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
        'outbound_channel' => true,
        'return_channel' => false,
        'disabled' => true,
        'enabled_parameters' => [
            'api_params',
            'disabled',
            'label_image_params',
            'label_watermark_params',
            'outbound_channel',
            'price_table',
            'price_table_weight_unit',
            'remote_extra_price',
            'remote_extra_table',
            'return_channel',
            'tracking_url',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ],
    ],
    'UPS_Mail_Innovations_Return' => [
        'name' => 'UPS Mail Innovations Return',
        'chinese_name' => '邮政退件渠道',
        'english_name' => 'UPS Mail Innovations Return',
        'api' => 'ups',
        'api_params' => [
            'Service' => [
                'Code' => 'M7',
                'ReturnLabelType' => 'SINGLE_MAIL_INNOVATIONS_RETURN',
            ],
            'extra_price_func' => function ($weight, $length, $width, $height, $extraParams, $withOverResults = false, $userId = null) {
                $priceList = [
                    'over_long_price' => 0,
                    'over_weight_price' => 0,
                    'over_large_price' => 0,
                ];

                if ($length >= 50 || $width >= 50 || $height >= 50) {
                    $priceList['over_long_price'] = 5;
                }

                if ($length >= 70 || $width >= 70 || $height >= 70) {
                    $priceList['over_long_price'] = 15;
                }

                $price = max($priceList);

                //都是超长附加费
                if ($withOverResults) {
                    return array_merge([
                        "extra_price" => $price,
                        "over_long" => $price > 0,
                        "meta" => [
                            'weight' => $weight,
                            'length' => $length,
                            'width' => $width,
                            'height' => $height,
                        ],
                    ], $priceList);
                }
                return $price;
            },
        ],
        // 旺季时间段
        'busy_season_time_slot' => [
            'start_at' => '2024-01-01',
            'end_at' => '2024-01-13', // 截止日期是计算到了当天最后一毫秒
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
        'residential_extra_price' => 2.2,
        'vol_weight_parameter' => 10000,
        'zone_table' => 'ups_mail_return',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'price_table' => 'ups_mail_return',
        'price_table_weight_unit' => 'g',
        'weight_limit' => '0-31751.465',
        'weight_limit_unit' => 'g',
        'label_image_params' => [
            'rotate' => '90'
        ],
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
        'outbound_channel' => false,
        'return_channel' => true,
        'disabled' => true,
        'enabled_parameters' => [
            'api_params',
            'disabled',
            'label_image_params',
            'label_watermark_params',
            'outbound_channel',
            'price_table',
            'price_table_weight_unit',
            'return_channel',
            'tracking_url',
            'use_remote_zone',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ],
    ],
    // 'UPS_Express' => [
    //     'name' => 'UPS Express',
    //     'chinese_name' => 'UPS Express',
    //     'english_name' => 'UPS Express',
    //     'api' => 'ups',
    //     'api_params' => [
    //         'Service' => [
    //             'Code' => '07'
    //         ],
    //         'Packing' => [
    //             'Code' => '63'
    //         ]
    //     ],
    //     'vol_weight_parameter' => 7000,
    //     'label_image_params' => [
    //         'rotate' => '90'
    //     ],
    //     'label_watermark_params' => [
    //         'gravity' => 'SouthWest'
    //     ],
    //     'disabled' => true,
    // ],
    // 'UPS_Expedited_Mail_Innovation_Exp' => [
    //     'name' => 'UPS Expedited Mail Innovation Exp',
    //     'chinese_name' => 'UPS Expedited Mail Innovation Exp',
    //     'english_name' => 'UPS Expedited Mail Innovation Exp',
    //     'api' => 'ups',
    //     'api_params' => [
    //         'Service' => [
    //             'Code' => 'M4'
    //         ],
    //         'Packing' => [
    //             'Code' => '63'
    //         ]
    //     ],
    //     'vol_weight_parameter' => 7000,
    //     'weight_limit' => '0-70',
    //     'weight_limit_unit' => 'lb',
    //     'label_image_params' => [
    //         'rotate' => '90',
    //     ],
    //     'label_watermark_params' => [
    //         'gravity' => 'SouthWest',
    //         'dx' => 100
    //     ],
    //     'zone_table' => 'ups_mi_exp',
    //     'price_table' => 'ups_mi_exp',
    //     'price_table_weight_unit' => 'g',
    //     'tracking_url' => $trackingUrl,
    // ],
    // 'UPS_Expedited_Mail_Innovation_Exp+' => [
    //     'name' => 'UPS Expedited Mail Innovation Exp+',
    //     'chinese_name' => 'UPS Expedited Mail Innovation Exp+',
    //     'english_name' => 'UPS Expedited Mail Innovation Exp+',
    //     'api' => 'ups',
    //     'api_params' => [
    //         'Service' => [
    //             'Code' => 'M4'
    //         ],
    //         'Packing' => [
    //             'Code' => '63'
    //         ]
    //     ],
    //     'vol_weight_parameter' => 7000,
    //     'weight_limit' => '0-70',
    //     'weight_limit_unit' => 'lb',
    //     'label_image_params' => [
    //         'rotate' => '90',
    //     ],
    //     'label_watermark_params' => [
    //         'gravity' => 'SouthWest',
    //         'dx' => 100
    //     ],
    //     'zone_table' => 'default_zone',
    //     'price_table' => 'ups_mi_exp_plus',
    //     'price_table_weight_unit' => 'g',
    //     'tracking_url' => $trackingUrl,
    // ],
    // 'UPS_Priority_Mail_Innovation_E_Packet' => [
    //     'name' => 'UPS Priority Mail Innovation E-Packet',
    //     'chinese_name' => 'UPS Priority Mail Innovation E-Packet',
    //     'english_name' => 'UPS Priority Mail Innovation E-Packet',
    //     'api' => 'ups',
    //     'api_params' => [
    //         'Service' => [
    //             'Code' => 'M5'
    //         ],
    //         'Packing' => [
    //             'Code' => '57'
    //         ]
    //     ],
    //     'vol_weight_parameter' => 7000,
    //     'weight_limit' => '0-4.4',
    //     'weight_limit_unit' => 'lb',
    //     'length_limit' => '<24',
    //     'international_channel' => true,
    //     'label_image_params' => [
    //         'rotate' => '90',
    //     ],
    //     'label_watermark_params' => [
    //         'gravity' => 'SouthWest',
    //         'dx' => 100
    //     ],
    //     'tracking_url' => $trackingUrl,
    // ],
    // 'UPS_Priority_Mail_Innovation_IPA' => [
    //     'name' => 'UPS Priority Mail Innovation IPA',
    //     'chinese_name' => 'UPS Priority Mail Innovation IPA',
    //     'english_name' => 'UPS Priority Mail Innovation IPA',
    //     'api' => 'ups',
    //     'api_params' => [
    //         'Service' => [
    //             'Code' => 'M5'
    //         ],
    //         'Packing' => [
    //             'Code' => '57'
    //         ]
    //     ],
    //     'vol_weight_parameter' => 7000,
    //     'weight_limit' => '0-4.4',
    //     'weight_limit_unit' => 'lb',
    //     'length_limit' => '<24',
    //     'international_channel' => true,
    //     'label_image_params' => [
    //         'rotate' => '90',
    //     ],
    //     'label_watermark_params' => [
    //         'gravity' => 'SouthWest',
    //         'dx' => 100
    //     ],
    //     'tracking_url' => $trackingUrl,
    // ],
    // 'UPS_Priority_Mail_Innovation_ISAL' => [
    //     'name' => 'UPS Priority Mail Innovation ISAL',
    //     'chinese_name' => 'UPS Priority Mail Innovation ISAL',
    //     'english_name' => 'UPS Priority Mail Innovation ISAL',
    //     'api' => 'ups',
    //     'api_params' => [
    //         'Service' => [
    //             'Code' => 'M5'
    //         ],
    //         'Packing' => [
    //             'Code' => '57'
    //         ]
    //     ],
    //     'vol_weight_parameter' => 7000,
    //     'weight_limit' => '0-4.4',
    //     'weight_limit_unit' => 'lb',
    //     'length_limit' => '<24',
    //     'international_channel' => true,
    //     'label_image_params' => [
    //         'rotate' => '90',
    //     ],
    //     'label_watermark_params' => [
    //         'gravity' => 'SouthWest',
    //         'dx' => 100
    //     ],
    //     'tracking_url' => $trackingUrl,
    // ]
];
// @codingStandardsIgnoreEnd
