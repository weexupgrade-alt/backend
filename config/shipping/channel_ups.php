<?php

$trackingUrl = 'https://wwwapps.ups.com/tracking/tracking.cgi?tracknum=';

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
            //  超长附加费、超重附加费、超大件附加费 计算
            'extra_price_func' => function ($weight, $length, $width, $height, $withOverResults = false, $userId = null) {
                $OVER_LONG_PRICE = 13; // 超长附加费
                $OVER_WEIGHT_PRICE = 17.5; // 超重附加费
                $OVER_LARGE_PRICE = 85; // 超大件附加费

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
                $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 90 : 0;

                $calcWeight = max($weight, $overlengthWeight);
                // 50lb = 22500g
                $overWeight = $calcWeight > 50;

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
            'zonea' => 5.5,
            'zoneb' => 6.5,
            'mountainous' => 13.5,
            'alaska' => 38,
            'hawaii' => 16.5,
        ],
        'label_image_params' => [
            'rotate' => '90'
        ],
        'label_watermark_params' => [
            'g' => 'sw',
            'y' => '85'
        ],
        'tracking_url' => $trackingUrl,
        'outbound_channel' => true,
        'return_channel' => true,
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
            'extra_price_func' => function ($weight, $length, $width, $height, $withOverResults = false, $userId = null) {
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
                $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 90 : 0;

                $calcWeight = max($weight, $overlengthWeight);
                // 50lb = 22500g
                $overWeight = $calcWeight > 50;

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
        'label_watermark_params' => [
            'g' => 'sw',
            'y' => '85'
        ],
        'tracking_url' => $trackingUrl,
        'outbound_channel' => true,
        'return_channel' => false,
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
            'extra_price_func' => function ($weight, $length, $width, $height, $withOverResults = false, $userId = null) {
                $priceList = [
                    'over_long_price' => 0,
                    'over_weight_price' => 0,
                    'over_large_price' => 0,
                ];

                if (Helper::isAliUser($userId)) {
                    $lengthArr = [$length, $width, $height];
                    rsort($lengthArr);

                    if ($lengthArr[0] >= 40 && $lengthArr[1] >= 40) {
                        $priceList['over_long_price'] = 15;
                    }

                    if ($length >= 65 || $width >= 65 || $height >= 65) {
                        $priceList['over_long_price'] = 15;
                    }
                } else {
                    if ($length >= 50 || $width >= 50 || $height >= 50) {
                        $priceList['over_long_price'] = 5;
                    }

                    if ($length >= 70 || $width >= 70 || $height >= 70) {
                        $priceList['over_long_price'] = 15;
                    }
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
        'vol_weight_parameter' => 10000,
        'zone_table' => 'ups_mail_return',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'price_table' => 'ups_mail_return',
        'price_table_weight_unit' => 'g',
        'weight_limit' => '0-70',
        'weight_limit_unit' => 'lb',
        'label_image_params' => [
            'rotate' => '90'
        ],
        'label_watermark_params' => [
            'g' => 'sw',
            'y' => '85'
        ],
        'tracking_url' => $trackingUrl,
        'outbound_channel' => false,
        'return_channel' => true,
        'disabled' => true,
    ],
    'UPS_CAD_GRD' => [
        'name' => 'UPS Ground CAD',
        'chinese_name' => 'UPS 加币 地面服务',
        'english_name' => 'UPS Ground CAD',
        'api' => 'ups_cad',
        'api_params' => [
            'Service' => [
                'Code' => '03',
                'ReturnLabelType' => 'RETURN_ORDER',
            ],
            //  超长附加费、超重附加费、超大件附加费 计算
            'extra_price_func' => function ($weight, $length, $width, $height, $withOverResults = false, $userId = null) {
                $OVER_LONG_PRICE = 20; // 超长附加费
                $OVER_WEIGHT_PRICE = 22; // 超重附加费
                $OVER_LARGE_PRICE = 125; // 超大件附加费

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
                $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 90 : 0;

                $calcWeight = max($weight, $overlengthWeight);
                // 50.71lb = 23000g
                $overWeight = $calcWeight > 50.71;

                // 超长附加费
                if ($lengthArr[0] >= 121 || $lengthArr[1] > 76) {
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
                        "over_long" => ($overlength || $lengthArr[0] > 121 || $lengthArr[1] > 76),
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
            'sigconPrice' => 5,
//            'requiredMeta' => ['service'],
        ],
        'vol_weight_parameter' => 7000,
        'zone_table' => 'ups_cad_ground',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'remote_zone_table' => 'ups_cad_ground',
        'price_table' => 'ups_cad_ground',
        'price_table_weight_unit' => 'g',
        'weight_limit' => '0-67500)',
        'weight_limit_unit' => 'g',
        // 如果设定了偏远地区，那么筛选偏远地区的时候，是否使用区间的形式（form-to）来查找区间
        'remote_filter_method' => 'interval',
        'remote_extra_table' => 'ups_cad_zone',
        'remote_extra_price' => [
            'zonea' => 4,
            'zoneb' => 4,
            'zonec' => 16,
            'zoned' => 40,
        ],
        'label_image_params' => [
            'rotate' => '90'
        ],
        'label_watermark_params' => [
            'g' => 'sw',
            'y' => '85'
        ],
        'tracking_url' => $trackingUrl,
        'outbound_channel' => true,
        'return_channel' => true,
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
