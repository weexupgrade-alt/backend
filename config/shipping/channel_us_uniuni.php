<?php

return [
    'UNIUNI' => [
        'name' => 'UNIUNI',
        'chinese_name' => 'UNIUNI小包',
        'english_name' => 'UNIUNI',
        'api' => 'uniuni',
        'api_params' => [
            //  超长附加费、 计算
            'extra_price_func' => function ($weight, $length, $width, $height, $extraParams, $withOverResults = false, $userId = null) {
                $OVER_LONG_PRICE = 15; // 超长附加费
                $OVER_LARGE_PRICE = 30; // 超大件附加费

                // 几个附加费，初始化为0
                $priceList = [
                    'over_long_price' => 0,
                    'over_weight_price' => 0,
                    'over_large_price' => 0,
                ];

                $lengthArr = [$length, $width, $height];
                rsort($lengthArr);

                $calcLength = $length * $width * $height;

                $overlength = $calcLength > 27000;

                // 超长附加费
                if ($lengthArr[0] > 50) {
                    $priceList['over_long_price'] = $OVER_LONG_PRICE;
                }
                // 超大件附加费；
                if ($overlength) {
                    $priceList['over_large_price'] = $OVER_LARGE_PRICE;
                }

                // 附加费叠加收取
                $price = array_sum($priceList);

                if ($withOverResults) {
                    return array_merge([
                        "extra_price" => $price,
                        "over_long" => ($lengthArr[0] > 50),
                        "meta" => [
                            'weight' => $weight,
                            'length' => $length,
                            'width' => $width,
                            'height' => $height,
                            'calc_length' => $calcLength,
                        ],
                    ], $priceList);
                }
                return $price;
            },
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
        'vol_weight_parameter' => 7000,
        'zone_table' => 'uniuni_zone',
        'use_warehouse_zone' => 'true',
        'longest_side' => '0-50)',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<27000',
        'price_table' => 'uniuni',
        'price_table_weight_unit' => 'g',
        'weight_limit' => '0-450)',
        'weight_limit_unit' => 'g',
        'domestic_channel' => true,
        'outbound_channel' => true,
        'label_watermark_params' => [
            'g' => 'sw',
            'x' => '5',
            'y' => '25'
        ],
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'domestic_channel',
            'label_watermark_params',
            'length_limit',
            'outbound_channel',
            'price_table',
            'price_table_weight_unit',
            'remote_extra_price',
            'remote_extra_table',
            'return_channel',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
            'longest_side',
            'volume_equation',
            'volume_limit'
        ]
    ],
    'UNIUNI_PLUS' => [
        'name' => 'UNIUNI PLUS',
        'chinese_name' => 'UNIUNI大包',
        'english_name' => 'UNIUNI PLUS',
        'api' => 'uniuni',
        'api_params' => [
            //  超长附加费、 计算
            'extra_price_func' => function ($weight, $length, $width, $height, $extraParams, $withOverResults = false, $userId = null) {
                $OVER_LONG_PRICE = 15; // 超长附加费
                $OVER_LARGE_PRICE = 30; // 超大件附加费

                // 几个附加费，初始化为0
                $priceList = [
                    'over_long_price' => 0,
                    //'over_weight_price' => 0,
                    'over_large_price' => 0,
                ];

                $lengthArr = [$length, $width, $height];
                rsort($lengthArr);

                $calcLength = $length * $width * $height;

                $overlength = $calcLength > 27000;

                // 超长附加费
                if ($lengthArr[0] > 50) {
                    $priceList['over_long_price'] = $OVER_LONG_PRICE;
                }
                // 超大件附加费；
                if ($overlength) {
                    $priceList['over_large_price'] = $OVER_LARGE_PRICE;
                }

                // 附加费叠加收取
                $price = array_sum($priceList);

                if ($withOverResults) {
                    return array_merge([
                        "extra_price" => $price,
                        "over_long" => ($lengthArr[0] > 50),
                        "meta" => [
                            'weight' => $weight,
                            'length' => $length,
                            'width' => $width,
                            'height' => $height,
                            'calc_length' => $calcLength,
                        ],
                    ], $priceList);
                }
                return $price;
            },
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
        'vol_weight_parameter' => 7000,
        'zone_table' => 'uniuni_zone',
        'use_warehouse_zone' => 'true',
        'longest_side' => '0-50)',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<27000',
        'price_table' => 'uniuni_plus',
        'price_table_weight_unit' => 'g',
        'weight_limit' => '450-13500)',
        'weight_limit_unit' => 'g',
        'domestic_channel' => true,
        'outbound_channel' => true,
        'label_watermark_params' => [
            'g' => 'sw',
            'x' => '5',
            'y' => '25'
        ],
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'domestic_channel',
            'label_watermark_params',
            'length_limit',
            'outbound_channel',
            'price_table',
            'price_table_weight_unit',
            'remote_extra_price',
            'remote_extra_table',
            'return_channel',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
            'longest_side',
            'volume_equation',
            'volume_limit'
        ]
    ],
];
