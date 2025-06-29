<?php

// @codingStandardsIgnoreStart
return [
    'POST_CAD' => [
        'name' => 'POST CAD',
        'chinese_name' => 'POST CAD 地面服务',
        'english_name' => 'POST CAD Ground',
        'api' => 'post_cad',
        'api_params' => [
            'Service' => [
                'Code' => '03',
                'ReturnLabelType' => 'RETURN_ORDER',
            ],
            //  超长附加费、 计算
            'extra_price_func' => function ($weight, $length, $width, $height, $extraParams, $withOverResults = false, $userId = null) {
                $OVER_LONG_PRICE = 28; // 超长附加费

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
                // 90lb = 40500g; note: 当前渠道应该只收取超长附加费，如果后续确定不收取超重附加费，需要去掉相关计算逻辑
                $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 40500 : 0;

                $calcWeight = max($weight, $overlengthWeight);
                // 50lb = 22500g； note: 当前渠道应该只收取超长附加费，如果后续确定不收取超重附加费，需要去掉相关计算逻辑
                $overWeight = $calcWeight > 22500;

                // 超长附加费
                if ($lengthArr[0] > 100 || $lengthArr[1] > 100 || $lengthArr[2] > 100) {
                    $priceList['over_long_price'] = $OVER_LONG_PRICE;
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
                        "over_long" => ($lengthArr[0] > 100 || $lengthArr[1] > 100 || $lengthArr[2] > 100),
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
            'sigconPrice' => 3.5,
//            'requiredMeta' => ['service'],
        ],
        // 旺季时间段
        'busy_season_time_slot' => [
            'start_at' => date('Y') . '-01-01',
            'end_at' => date('Y') . '-12-31', // 截止日期是计算到了当天最后一毫秒
        ],
        // 旺季附加费的配置
        // 注意，此渠道为加币渠道，在填写数据时应当额外确认下是否需要收取旺季附加费，如果收，加币收取的金额是多少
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
        'zone_table' => 'post_cad_ground',
        'use_warehouse_zone' => 'true',
        'length_limit' => '<200',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<300',
        'dimension_limit_unit' => 'cm',
        // 'use_remote_zone' => 'true',
        // 'remote_zone_table' => 'ups_ground',
        'price_table' => 'post_cad_ground',
        'price_table_weight_unit' => 'g',
        'weight_limit' => '0-30000)',
        'weight_limit_unit' => 'g',
        'remote_extra_table' => 'ups_zone',
        'domestic_channel' => true,
        'remote_extra_price' => [
        ],
        'label_watermark_params' => [
            'g' => 'sw',
            'x' => '5',
            'y' => '165'
        ],
//        'tracking_url' => $trackingUrl,
        'outbound_channel' => true,
        'return_channel' => true,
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
// @codingStandardsIgnoreEnd
