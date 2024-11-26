<?php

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
            'extra_price_func' => function ($weight, $length, $width, $height, $extraParams, $withOverResults = false, $userId = null) {
                $OVER_LONG_PRICE = 16.5; // 超长附加费
                $OVER_WEIGHT_PRICE = 20; // 超重附加费
                $OVER_LARGE_PRICE = 100; // 超大件附加费

                // 几个附加费，初始化为0
                $priceList = [
                    'over_long_price' => 0,
                    'over_weight_price' => 0,
                    'over_large_price' => 0,
                ];

                $lengthArr = [$length, $width, $height];
                rsort($lengthArr);

                $calcLength = $length + ($width + $height) * 2;

                $overlength = $calcLength > 330 && $calcLength < 419;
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
                        "over_long" => ($overlength || $overlength2 || $lengthArr[0] > 121 || $lengthArr[1] > 76),
                        "over_long_weight" => $overlengthWeight,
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
            // 自有FedEx渠道，支持签名费
            'sigconPrice' => 6,
            'requiredMeta' => ['service'],
            'switch' => [
                [
                    'class' => ['App\DirectOrder'],
                    // 数组中的客户切换渠道接口；*表示所有客户都要切换渠道接口
                    'users' => ['*'],
                    // 绝对指定接口
                    'rule' => 'absolute',
                    'api' => 'ck1_fedex',
                ],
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
            'extra_price_func' => function ($weight, $length, $width, $height, $extraParams, $withOverResults = false, $userId = null) {
                $OVER_LONG_PRICE = 7.5; // 超长附加费
                $OVER_WEIGHT_PRICE = 9.5; // 超重附加费
                $OVER_LARGE_PRICE = 0; // 超大件附加费

                // 不同区域对应不同的超大件附加费
                if (!isset($extraParams['shippingZone'])) {
                    throw new \App\Exceptions\LogicException('缺少邮编分区参数');
                }
                $shippingZone = $extraParams['shippingZone'];
                if ($shippingZone == 2 || $shippingZone == 3 || $shippingZone == 4) {
                    $OVER_LARGE_PRICE = 46;
                } elseif ($shippingZone == 5 || $shippingZone == 6) {
                    $OVER_LARGE_PRICE = 50;
                } elseif ($shippingZone == 7 || $shippingZone == 8) {
                    $OVER_LARGE_PRICE = 55;
                } else {
                    throw new \App\Exceptions\LogicException('获取超大附加费时未识别到邮编分区');
                }

                // 几个附加费，初始化为0
                $priceList = [
                    'over_long_price' => 0,
                    'over_weight_price' => 0,
                    'over_large_price' => 0,
                ];

                $lengthArr = [$length, $width, $height];
                rsort($lengthArr);

                $calcLength = $length + ($width + $height) * 2;

                $overlength = $calcLength > 330 && $calcLength < 419;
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
                        "over_long" => ($overlength || $overlength2 || $lengthArr[0] > 121 || $lengthArr[1] > 76),
                        "over_long_weight" => $overlengthWeight,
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
            // 自有FedEx渠道，支持签名费
            'sigconPrice' => 7,
            'requiredMeta' => ['service'],
            'switch' => [],
        ],
        'weight_limit' => '0-67500)',
        'weight_limit_unit' => 'g',
        'length_limit' => '<274',
        'width_limit' => '<274',
        'height_limit' => '<274',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<419',
        'dimension_limit_unit' => 'cm',
        'vol_weight_parameter' => 8000,
        'zone_table' => 'fedex_zone',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'remote_extra_table' => 'fedex_zone',
        'remote_extra_price' => [
            'zonea' => 3.5,
            'zoneb' => 4,
            'mountainous' => 7,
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
    ]
];
