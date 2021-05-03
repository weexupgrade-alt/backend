<?php

$watermarkParams = [
    'gravity' => 'NorthEast',
    'dx' => '46',
    'dy' => '930'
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
                // 自有FedEx渠道，支持签名费
                // 'sigconPrice' => 3.25,
                // 'requiredMeta' => ['service'],
            ],
            'switch' => [
                'class' => 'App\OutboundOrder',
                'users' => [
                    // 81000,
                    //用户ID列表，出现在该列表中的用户，切换渠道接口到出口易
                ],
                'api' => 'ck1_fedex',
            ],
        ],
        'weight_limit' => '0-150',
        'weight_limit_unit' => 'lb',
        'length_limit' => '<274',
        'width_limit' => '<274',
        'height_limit' => '<274',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<419',
        'dimension_limit_unit' => 'in',
        'vol_weight_parameter' => 7000,
        'zone_table' => 'fedex_zone',
        'use_warehouse_zone' => 'true',
        'remote_extra_table' => 'fedex_zone',
        'remote_extra_price' => [
            'zonea' => 4,
            'zoneb' => 5.5,
        ],
        'price_table' => 'fedex_ground',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'https://www.fedex.com/apps/fedextrack/index.html?tracknumbers=',
    ]
];
