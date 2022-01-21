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
            // 自有FedEx渠道，支持签名费
            'sigconPrice' => 5.5,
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
        'use_remote_zone' => 'true',
        'remote_extra_table' => 'fedex_zone',
        'remote_extra_price' => [
            'zonea' => 4.5,
            'zoneb' => 5.5,
        ],
        'price_table' => 'fedex_ground',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => 'https://www.fedex.com/apps/fedextrack/index.html?tracknumbers=',
    ]
];
