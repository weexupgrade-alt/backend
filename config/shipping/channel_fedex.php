<?php

$watermarkParams = [
    'g' => 'nw',
    'x' => '46',
    'y' => '930'
];

return [
    'FedEx' => [
        'name' => 'FedEx',
        'chinese_name' => 'FedEx',
        'english_name' => 'FedEx',
        'api' => 'fedex', // 默认使用官方接口
        'api_params' => [
            'Service' => [
                'Code' => 'ULC',
            ],
            'extra_price_func' => function ($weight, $length, $width, $height, $withOverResults = false, $userId = null) {
                $OVER_LENGTH_PRICE = 16.5; // 超长附加费
                $OVER_WEIGHT_PRICE = 20; // 超重附加费
                $OVER_BIG_PRICE = 100; // 超大件附加费

                $priceList = [0];

                $lengthArr = [$length, $width, $height];
                rsort($lengthArr);

                $calcLength = $length + ($width + $height) * 2;

                $overlength = $calcLength > 330 && $calcLength < 419;
                $overlength2 = $calcLength >= 266 && $calcLength <= 330;
                // 90lb = 40500g
                $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 90 : 0;

                $calcWeight = max($weight, $overlengthWeight);
                // 50lb = 22500g
                $overWeight = $calcWeight > 50;

                // 超大件附加费；
                if ($overlength || $lengthArr[0] > 243) {
                    $priceList[] = $OVER_BIG_PRICE;
                }

                // 超长附加费
                if (($lengthArr[0] >= 121 && $lengthArr[0] <= 243) || $lengthArr[1] > 76 || $overlength2) {
                    $priceList[] = $OVER_LENGTH_PRICE;
                }

                // 超重附加费
                if ($overWeight) {
                    $priceList[] = $OVER_WEIGHT_PRICE;
                }

                $price = max($priceList);

                if ($withOverResults) {
                    return [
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
                    ];
                } else if ($price == $OVER_LENGTH_PRICE){
                    return new \App\Services\Charge\ChargeItem(\App\Services\Charge\Manager\ChargeManager::CHARGE_NAME_OVER_LENGTH, $price);
                }else if ($price == $OVER_WEIGHT_PRICE){
                    return new \App\Services\Charge\ChargeItem(\App\Services\Charge\Manager\ChargeManager::CHARGE_NAME_OVER_WEIGHT, $price);
                }else if ($price == $OVER_BIG_PRICE){
                    return new \App\Services\Charge\ChargeItem(\App\Services\Charge\Manager\ChargeManager::CHARGE_NAME_OVER_BIG,$price);
                }else{
                    return null;
                }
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
                    'api' => [100 => 'fedex',  0 => 'ck1_fedex'],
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
        'price_table' => 'fedex_ground',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'https://www.fedex.com/apps/fedextrack/index.html?tracknumbers=',
    ]
];
