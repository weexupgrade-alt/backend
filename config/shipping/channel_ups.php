<?php

$trackingUrl = 'https://wwwapps.ups.com/tracking/tracking.cgi?tracknum=';

return [
    'UPS_Grd' => [
        'name' => 'UPS Ground',
        'chinese_name' => 'UPS Ground',
        'english_name' => 'UPS Ground',
        'api' => 'ups',
        'api_params' => [
            'Service' => [
                'Code' => '03'
            ],
            'sigconPrice' => 5.5,
            'requiredMeta' => ['service'],
        ],
        'vol_weight_parameter' => 6000,
        'zone_table' => 'ups_ground',
        // 'remote_zone_table' => 'ups_ground',
        'use_warehouse_zone' => 'true',
        // 'use_remote_zone' => 'true',
        'price_table' => 'ups_ground',
        'price_table_weight_unit' => 'g',
        'weight_limit' => '0-150',
        'weight_limit_unit' => 'lb',
        'remote_extra_table' => 'ups_zone',
        'remote_extra_price' => [
            'zonea' => 4.5,
            'zoneb' => 5.5,
        ],
        'label_image_params' => [
            'rotate' => '90'
        ],
        'label_watermark_params' => [
            'g' => 'sw',
            'y' => '85'
        ],
        'tracking_url' => $trackingUrl,
        'outbound_channel' => true,
        'return_channel' => true,
    ],
    'UPS_Mail_Innovations_Return' => [
        'name' => 'UPS Mail Innovations Return',
        'chinese_name' => '邮政退件渠道',
        'english_name' => 'UPS Mail Innovations Return',
        'api' => 'ups',
        'api_params' => [
            'Service' => [
                'Code' => '03'
            ],
            'sigconPrice' => 5.5,
            'requiredMeta' => ['service'],
        ],
        'vol_weight_parameter' => 6000,
        'zone_table' => 'ups_ground',
        // 'remote_zone_table' => 'ups_ground',
        'use_warehouse_zone' => 'true',
        // 'use_remote_zone' => 'true',
        'price_table' => 'ups_ground',
        'price_table_weight_unit' => 'g',
        'weight_limit' => '0-150',
        'weight_limit_unit' => 'lb',
        'remote_extra_table' => 'ups_zone',
        'remote_extra_price' => [
            'zonea' => 4.5,
            'zoneb' => 5.5,
        ],
        'label_image_params' => [
            'rotate' => '90'
        ],
        'label_watermark_params' => [
            'g' => 'sw',
            'y' => '85'
        ],
        'tracking_url' => $trackingUrl,
        'outbound_channel' => false,
        'return_channel' => true,
    ],
    // 'UPS_Express' => [
    //     'name' => 'UPS Express',
    //     'chinese_name' => 'UPS Express',
    //     'english_name' => 'UPS Express',
    //     'api' => 'ups',
    //     'api_params' => [
    //         'Service' => [
    //             'Code' => '07'
    //         ],
    //         'Packing' => [
    //             'Code' => '63'
    //         ]
    //     ],
    //     'vol_weight_parameter' => 7000,
    //     'label_image_params' => [
    //         'rotate' => '90'
    //     ],
    //     'label_watermark_params' => [
    //         'gravity' => 'SouthWest'
    //     ],
    //     'disabled' => true,
    // ],
    // 'UPS_Expedited_Mail_Innovation_Exp' => [
    //     'name' => 'UPS Expedited Mail Innovation Exp',
    //     'chinese_name' => 'UPS Expedited Mail Innovation Exp',
    //     'english_name' => 'UPS Expedited Mail Innovation Exp',
    //     'api' => 'ups',
    //     'api_params' => [
    //         'Service' => [
    //             'Code' => 'M4'
    //         ],
    //         'Packing' => [
    //             'Code' => '63'
    //         ]
    //     ],
    //     'vol_weight_parameter' => 7000,
    //     'weight_limit' => '0-70',
    //     'weight_limit_unit' => 'lb',
    //     'label_image_params' => [
    //         'rotate' => '90',
    //     ],
    //     'label_watermark_params' => [
    //         'gravity' => 'SouthWest',
    //         'dx' => 100
    //     ],
    //     'zone_table' => 'ups_mi_exp',
    //     'price_table' => 'ups_mi_exp',
    //     'price_table_weight_unit' => 'g',
    //     'tracking_url' => $trackingUrl,
    // ],
    // 'UPS_Expedited_Mail_Innovation_Exp+' => [
    //     'name' => 'UPS Expedited Mail Innovation Exp+',
    //     'chinese_name' => 'UPS Expedited Mail Innovation Exp+',
    //     'english_name' => 'UPS Expedited Mail Innovation Exp+',
    //     'api' => 'ups',
    //     'api_params' => [
    //         'Service' => [
    //             'Code' => 'M4'
    //         ],
    //         'Packing' => [
    //             'Code' => '63'
    //         ]
    //     ],
    //     'vol_weight_parameter' => 7000,
    //     'weight_limit' => '0-70',
    //     'weight_limit_unit' => 'lb',
    //     'label_image_params' => [
    //         'rotate' => '90',
    //     ],
    //     'label_watermark_params' => [
    //         'gravity' => 'SouthWest',
    //         'dx' => 100
    //     ],
    //     'zone_table' => 'default_zone',
    //     'price_table' => 'ups_mi_exp_plus',
    //     'price_table_weight_unit' => 'g',
    //     'tracking_url' => $trackingUrl,
    // ],
    // 'UPS_Priority_Mail_Innovation_E_Packet' => [
    //     'name' => 'UPS Priority Mail Innovation E-Packet',
    //     'chinese_name' => 'UPS Priority Mail Innovation E-Packet',
    //     'english_name' => 'UPS Priority Mail Innovation E-Packet',
    //     'api' => 'ups',
    //     'api_params' => [
    //         'Service' => [
    //             'Code' => 'M5'
    //         ],
    //         'Packing' => [
    //             'Code' => '57'
    //         ]
    //     ],
    //     'vol_weight_parameter' => 7000,
    //     'weight_limit' => '0-4.4',
    //     'weight_limit_unit' => 'lb',
    //     'length_limit' => '<24',
    //     'international_channel' => true,
    //     'label_image_params' => [
    //         'rotate' => '90',
    //     ],
    //     'label_watermark_params' => [
    //         'gravity' => 'SouthWest',
    //         'dx' => 100
    //     ],
    //     'tracking_url' => $trackingUrl,
    // ],
    // 'UPS_Priority_Mail_Innovation_IPA' => [
    //     'name' => 'UPS Priority Mail Innovation IPA',
    //     'chinese_name' => 'UPS Priority Mail Innovation IPA',
    //     'english_name' => 'UPS Priority Mail Innovation IPA',
    //     'api' => 'ups',
    //     'api_params' => [
    //         'Service' => [
    //             'Code' => 'M5'
    //         ],
    //         'Packing' => [
    //             'Code' => '57'
    //         ]
    //     ],
    //     'vol_weight_parameter' => 7000,
    //     'weight_limit' => '0-4.4',
    //     'weight_limit_unit' => 'lb',
    //     'length_limit' => '<24',
    //     'international_channel' => true,
    //     'label_image_params' => [
    //         'rotate' => '90',
    //     ],
    //     'label_watermark_params' => [
    //         'gravity' => 'SouthWest',
    //         'dx' => 100
    //     ],
    //     'tracking_url' => $trackingUrl,
    // ],
    // 'UPS_Priority_Mail_Innovation_ISAL' => [
    //     'name' => 'UPS Priority Mail Innovation ISAL',
    //     'chinese_name' => 'UPS Priority Mail Innovation ISAL',
    //     'english_name' => 'UPS Priority Mail Innovation ISAL',
    //     'api' => 'ups',
    //     'api_params' => [
    //         'Service' => [
    //             'Code' => 'M5'
    //         ],
    //         'Packing' => [
    //             'Code' => '57'
    //         ]
    //     ],
    //     'vol_weight_parameter' => 7000,
    //     'weight_limit' => '0-4.4',
    //     'weight_limit_unit' => 'lb',
    //     'length_limit' => '<24',
    //     'international_channel' => true,
    //     'label_image_params' => [
    //         'rotate' => '90',
    //     ],
    //     'label_watermark_params' => [
    //         'gravity' => 'SouthWest',
    //         'dx' => 100
    //     ],
    //     'tracking_url' => $trackingUrl,
    // ]
];
