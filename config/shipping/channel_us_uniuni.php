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
        'vol_weight_parameter' => 7000,
        'zone_table' => 'uniuni_zone',
        'use_warehouse_zone' => 'true',
        'longest_side' => '0-50)',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<27000',
        'price_table' => 'uniuni_plus',
        'price_table_weight_unit' => 'g',
        'weight_limit' => '0-13500)',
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
        ]
    ],
];
