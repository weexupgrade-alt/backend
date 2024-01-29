<?php

// $watermarkParams = [
//     'g' => 'ne',
//     'x' => '46',
//     'y' => '492'
// ];

$watermarkParams = [
    'g' => 'ne',
    'x' => '-5',
    'y' => '120'
];


// $globalWatermarkParams = [
//     'g' => 'ne',
//     'x' => '46',
//     'y' => '882'
// ];

$globalWatermarkParams = [
    'g' => 'ne',
    'x' => '-5',
    'y' => '200'
];


$trackingUrl = 'https://webtrack.dhlglobalmail.com/?trackingnumber=';

return [
    'DHL_EC_EXP' => [
        'name' => 'DHL EC EXP',
        'chinese_name' => 'DHL快速小包（EXP)',
        'english_name' => 'DHL EC EXP',
        'api' => 'dhl',
        'api_params' => [
            'orderedProduct' => 'EXP',
            'sigconPrice' => 3.25,
            'requiredMeta' => ['service'],
        ],
        'weight_limit' => '0-450)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-50)',
        'second_long_side' => '>0',
        'third_long_side' => '>0',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<56000',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<120',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'dhl_ec_zone',
        'price_table' => 'dhl_ec_exp',
        'price_table_weight_unit' => 'g',
        'use_warehouse_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
    ],
    'DHL_EC_EXP_PLUS' => [
        'name' => 'DHL EC EXP PLUS',
        'chinese_name' => 'DHL快速大包（EXP)',
        'english_name' => 'DHL EC EXP PLUS',
        'api' => 'dhl',
        'api_params' => [
            'orderedProduct' => 'EXP',
            'sigconPrice' => 3.25,
            'requiredMeta' => ['service'],
        ],
        'weight_limit' => '450-11250)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-50)',
        'second_long_side' => '>0',
        'third_long_side' => '>0',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<56000',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<120',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'dhl_ec_zone',
        'price_table' => 'dhl_ec_exp_plus',
        'price_table_weight_unit' => 'g',
        'use_warehouse_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
    ],
    'DHL_EC_MAX' => [
        'name' => 'DHL EC MAX',
        'chinese_name' => 'DHL急速大/小包（MAX)',
        'english_name' => 'DHL EC MAX',
        'api' => 'dhl',
        'api_params' => [
            'orderedProduct' => 'MAX',
            'sigconPrice' => 3.25,
            'requiredMeta' => ['service'],
        ],
        'weight_limit' => '0-11250)',
        'weight_limit_unit' => 'g',
        'longest_side' => '0-50)',
        'second_long_side' => '>0',
        'third_long_side' => '>0',
        'volume_equation' => 'L*W*H',
        'volume_limit' => '<56000',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<120',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'dhl_ec_zone',
        'price_table' => 'dhl_ec_exp_max',
        'price_table_weight_unit' => 'g',
        'use_warehouse_zone' => 'true',
        'use_remote_zone' => 'true',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
    ]
];
