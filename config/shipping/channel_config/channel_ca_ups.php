<?php

// @codingStandardsIgnoreStart
return [
    'UPS_CAD_GRD' => [
        'name' => 'UPS Ground CAD',
        'chinese_name' => 'UPS 地面服务',
        'english_name' => 'UPS Ground CAD',
        'api' => 'ups_cad',
        'api_params' => [
            'Service' => [
                'Code' => '11',
                'ReturnLabelType' => 'RETURN_ORDER',
            ],
            //  超长附加费、超重附加费、超大件附加费 计算
            'extra_price_func' => function ($weight, $length, $width, $height, $extraParams, $withOverResults = false, $userId = null) {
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
                $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 41000 : 0;

                $calcWeight = max($weight, $overlengthWeight);
                // 50.71lb = 23000g
                $overWeight = $calcWeight > 23000;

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
        // 旺季时间段
        'busy_season_time_slot' => [
            'start_at' => date('Y') . '-01-01',
            'end_at' => date('Y') . '-12-31', // 截止日期是计算到了当天最后一毫秒
        ],
        // 旺季附加费的配置
        /**
         * 此渠道是加币渠道，如果统一修改ups旺季附加费的话，此处需要额外确认，加币渠道的ups是否同步修改，
         * 并且加币和美元的收费一般来说肯定不一样，所以要小心客服的数据
         */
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
        'vol_weight_parameter' => 5000,
        'zone_table' => 'ups_cad_ground',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'remote_zone_table' => 'ups_cad_ground',
        'price_table' => 'ups_cad_ground',
        'price_table_weight_unit' => 'g',
        'length_limit' => '<274',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<419',
        'dimension_limit_unit' => 'cm',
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
            'x' => '5',
            'y' => '25'
        ],
//        'tracking_url' => $trackingUrl,
        'outbound_channel' => true,
        'return_channel' => true,
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'label_image_params',
            'label_watermark_params',
            'length_limit',
            'outbound_channel',
            'price_table',
            'price_table_weight_unit',
            'remote_extra_price',
            'remote_extra_table',
            'remote_filter_method',
            'remote_zone_table',
            'return_channel',
            'use_remote_zone',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ]
    ],
];
// @codingStandardsIgnoreEnd
