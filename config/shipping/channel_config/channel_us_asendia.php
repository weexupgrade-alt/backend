<?php

// @codingStandardsIgnoreStart
$trackingUrl = 'https://a1.asendiausa.com/tracking/?trackingnumber=';

// $watermarkParams = [
//     'fontsize' => 700,
//     'g' => 'nw',
//     'x' => '850',
//     'y' => '980'
// ];

$watermarkParams = [
    'fontsize' => 700,
    'g' => 'ne',
    'x' => '-5',
    'y' => '260'
];

return [
    'E-PAQ-SELECT' => [
        'name' => 'E-PAQ-SELECT',
        'chinese_name' => 'E-PAQ-SELECT',
        'english_name' => 'E-PAQ-SELECT',
        'api' => 'asendia',
        'api_params' => [
            'ProductCode' => 'A123'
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
        // 旺季住宅地址收费金额
        'residential_extra_price' => 0,
        'international_channel' => true,
        'weight_limit' => '0-29700',
        'weight_limit_unit' => 'g',
        'length_limit' => '<78.5',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<137',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'asendia_e_paq_zone',
        'price_table' => 'asendia_e_paq_select',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'international_channel',
            'label_watermark_params',
            'length_limit',
            'price_table',
            'price_table_weight_unit',
            'tracking_url',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ]
    ],
    'E-PAQ-STANDARD' => [
        'name' => 'E-PAQ-STANDARD',
        'chinese_name' => 'E-PAQ-STANDARD',
        'english_name' => 'E-PAQ-STANDARD',
        'api' => 'asendia',
        'api_params' => [
            'ProductCode' => 'PAR'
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
        // 旺季住宅地址收费金额
        'residential_extra_price' => 0,
        'international_channel' => true,
        'weight_limit' => '0-1996',
        'weight_limit_unit' => 'g',
        'length_limit' => '(15-60)',
        'height_limit' => '>10',
        'dimension_equation' => 'L+W+H',
        'dimension_limit' => '<91',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'asendia_e_paq_zone',
        'price_table' => 'asendia_e_paq_standard',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'height_limit',
            'international_channel',
            'label_watermark_params',
            'length_limit',
            'price_table',
            'price_table_weight_unit',
            'tracking_url',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ]
    ],
    'E-PAQ-PLUS' => [
        'name' => 'E-PAQ-PLUS',
        'chinese_name' => 'E-PAQ-PLUS',
        'english_name' => 'E-PAQ-PLUS',
        'api' => 'asendia',
        'api_params' => [
            'ProductCode' => 'SDU'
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
        // 旺季住宅地址收费金额
        'residential_extra_price' => 0,
        'international_channel' => true,
        'weight_limit' => '0-1996',
        'weight_limit_unit' => 'g',
        'length_limit' => '(15-60)',
        'height_limit' => '>10',
        'dimension_equation' => 'L+W+H',
        'dimension_limit' => '<91',
        'dimension_limit_unit' => 'cm',
        'zone_table' => 'asendia_e_paq_zone',
        'price_table' => 'asendia_e_paq_plus',
        'price_table_weight_unit' => 'g',
        'label_watermark_params' => $watermarkParams,
        'tracking_url' => $trackingUrl,
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'height_limit',
            'international_channel',
            'label_watermark_params',
            'length_limit',
            'price_table',
            'price_table_weight_unit',
            'tracking_url',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ]
    ],
];
// @codingStandardsIgnoreEnd
