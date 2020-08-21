<?php

$uspsWatermarkParams = [
    'gravity' => 'NorthEast',
    'dx' => '46',
    'dy' => '582'
];

$trackingUrl = 'https://tools.usps.com/go/TrackConfirmAction?tLabels=';

return [
    'USPS_FC_PACKAGE' => [
        'name' => 'United State Postal Service',
        'chinese_name' => '美国邮政小包',
        'english_name' => 'USPS First Class (Package)',
        'weight_limit' => '0-15.99',
        'weight_limit_unit' => 'oz',
        'length_limit' => '<34',
        'width_limit' => '<17',
        'height_limit' => '<17',
        // 'api' => 'kcl_usps',
        // 'api' => 'endicia',
        'api' => 'ck1_usps',
        'api_params' => [
            // 'MailClass' => 'First', // endicia
            // 'MailpieceShape' => 'Parcel'

            // 'Service' => [ // 开仓了
            //     'Code' => [
            //         ['USPS PriorityMail'], // >=455g
            //         ['USPS FirstClass'] // <455g
            //     ]
            // ],

            'Service' => [
                'Code' => 'ULU' // 出口易
            ],
        ],
        'label_watermark_params' => $uspsWatermarkParams,
        'zone_table' => 'usps_zone',
        'use_warehouse_zone' => 'true',
        'price_table' => 'usps_fc_pkg',
        'price_table_weight_unit' => 'oz',
        'outbound_channel' => true,
        'return_channel' => true,
        'tracking_url' => $trackingUrl,
    ],
    'USPS_FC_LETTER' => [
        'name' => 'United State Postal Service',
        'chinese_name' => 'USPS First Class Letter',
        'english_name' => 'USPS First Class Letter',
        'weight_limit' => '0-3.5',
        'weight_limit_unit' => 'oz',
        'api' => 'endicia',
        'api_params' => [
            'MailClass' => 'First',
            'MailpieceShape' => 'Flat'
        ],
        'label_watermark_params' => [
            'gravity' => 'NorthWest',
            'dx' => '50',
            'dy' => '50',
            'barCode' => true
        ],
        'price_table' => 'usps_fc_lt',
        'price_table_weight_unit' => 'g',
        'length_limit' => '<11.5',
        'width_limit' => '<6.125',
        'height_limit' => '<0.25',
    ],
    'USPS_PM' => [
        'name' => 'USPS Priority Mail',
        'chinese_name' => '美国邮政大包',
        'english_name' => 'USPS Priority Mail',
        'weight_limit' => '0-70',
        'weight_limit_unit' => 'lb',
        // 'api' => 'kcl_usps',
        // 'api' => 'endicia',
        'api' => 'ck1_usps',
        'api_params' => [
            // 'MailClass' => 'Priority', // endicia
            // 'MailpieceShape' => 'Parcel'

            // 'Service' => [ // 开仓了
            //     'Code' => [
            //         ['USPS PriorityMail'], // >=455g
            //         ['USPS FirstClass'] // <455g
            //     ]
            // ],

            'Service' => [
                'Code' => 'ULU' // 出口易
            ],
        ],
        'label_watermark_params' => $uspsWatermarkParams,
        'zone_table' => 'usps_zone',
        'use_warehouse_zone' => 'true',
        'price_table' => 'usps_pm',
        'price_table_weight_unit' => 'lb',
        'vol_weight' => true,
        'vol_weight_parameter' => 5000,
        //燃油附加费比例
        'fule_rate' => 0.21,
        //服务费比例
        'service_charge_rate' => 0.25,
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<108',
        'dimension_limit_unit' => 'in',
        'return_channel' => true,
        'outbound_channel' => true,
        'tracking_url' => $trackingUrl,
    ],
    'USPS_PM_FR_Env' => [
        'name' => 'United State Postal Service',
        'chinese_name' => '美国邮政PM信封',
        'english_name' => 'USPS Priority Mail Flat Rate Envelope',
        'weight_limit' => '0-70',
        'weight_limit_unit' => 'lb',
        'api' => 'endicia',
        'api_params' => [
            'MailClass' => 'Priority',
            'MailpieceShape' => 'FlatRateEnvelope'
        ],
        'label_watermark_params' => $uspsWatermarkParams,
        'price' => 5.95,
        'length_limit' => '<12.5',
        'height_limit' => '<9.5',
        'tracking_url' => $trackingUrl,
    ],
    'USPS_PM_FR_MB_1' => [
        'name' => 'United State Postal Service',
        'chinese_name' => '美国邮政PM中号盒子1',
        'english_name' => 'USPS Priority Mail Flat Rate Medium Box 1',
        'weight_limit' => '0-70',
        'weight_limit_unit' => 'lb',
        'api' => 'endicia',
        'api_params' => [
            'MailClass' => 'Priority',
            'MailpieceShape' => 'MediumFlatRateBox'
        ],
        'label_watermark_params' => $uspsWatermarkParams,
        'zone_table' => 'usps_zone',
        'use_warehouse_zone' => 'true',
        'price_table' => 'usps_pm',
        //燃油附加费比例
        'fule_rate' => 0.21,
        'price' => 12.4,
        //服务费比例
        'service_charge_rate' => 0.25,
        'length_limit' => '<11',
        'width_limit' => '<8.5',
        'height_limit' => '<5.5',
        'tracking_url' => $trackingUrl,
    ],
    'USPS_PM_FR_MB_2' => [
        'name' => 'United State Postal Service',
        'chinese_name' => '美国邮政PM中号盒子2',
        'english_name' => 'USPS Priority Mail Flat Rate Medium Box 2',
        'weight_limit' => '0-70',
        'weight_limit_unit' => 'lb',
        'api' => 'endicia',
        'api_params' => [
            'MailClass' => 'Priority',
            'MailpieceShape' => 'MediumFlatRateBox'
        ],
        'label_watermark_params' => $uspsWatermarkParams,
        'zone_table' => 'usps_zone',
        'use_warehouse_zone' => 'true',
        'price_table' => 'usps_pm',
        //燃油附加费比例
        'fule_rate' => 0.21,
        //服务费比例
        'service_charge_rate' => 0.25,
        'price' => 12.4,
        'tracking_url' => $trackingUrl,
    ],
    'USPS_PM_FR_LB' => [
        'name' => 'United State Postal Service',
        'chinese_name' => '美国邮政PM大号盒子',
        'english_name' => 'USPS Priority Mail Flat Rate Large Box',
        'weight_limit' => '0-70',
        'weight_limit_unit' => 'lb',
        'api' => 'endicia',
        'api_params' => [
            'MailClass' => 'Priority',
            'MailpieceShape' => 'LargeFlatRateBox'
        ],
        'label_watermark_params' => $uspsWatermarkParams,
        'zone_table' => 'usps_zone',
        'use_warehouse_zone' => 'true',
        'price_table' => 'usps_pm',
        'price' => 17.05,
        'tracking_url' => $trackingUrl,
    ],
    'USPS_FC_International' => [
        'name' => 'USPS First Class International',
        'chinese_name' => 'USPS First Class International',
        'english_name' => 'USPS First Class International',
        'api' => 'endicia',
        'api_params' => [
            'MailClass' => 'FirstClassMailInternational',
            'MailpieceShape' => 'Flat'
        ],
        'label_image_params' => [
            'rotate' => '90'
        ],
        'label_watermark_params' => [
            'gravity' => 'SouthWest',
            'dx' => 100,
        ],
        'weight_limit' => '0-15.99',
        'weight_limit_unit' => 'oz',
        'length_limit' => '<34',
        'width_limit' => '<17',
        'height_limit' => '<17',
        'international_channel' => true,
        'tracking_url' => $trackingUrl,
    ],
    'USPS_PM_International' => [
        'name' => 'USPS Priority Mail International',
        'chinese_name' => 'USPS Priority Mail International',
        'english_name' => 'USPS Priority Mail International',
        'api' => 'endicia',
        'api_params' => [
            'MailClass' => 'PriorityMailInternational',
            'MailpieceShape' => 'LargeFlatRateBox'
        ],
        'label_image_params' => [
            'rotate' => '90'
        ],
        'label_watermark_params' => [
            'gravity' => 'SouthWest',
            'dx' => 50,
            'dy' => 920,
        ],
        'weight_limit' => '0-70',
        'weight_limit_unit' => 'lb',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<108',
        'dimension_limit_unit' => 'in',
        'international_channel' => true,
        'zone_table' => 'usps_international',
        'price_table' => 'usps_international',
        'tracking_url' => $trackingUrl,
    ],
    'USPS_PM_EXP_International' => [
        'name' => 'USPS Priority Express Mail International',
        'chinese_name' => 'USPS Priority Express Mail International',
        'english_name' => 'USPS Priority Express Mail International',
        'api' => 'endicia',
        'api_params' => [
            'MailClass' => 'PriorityMailExpressInternational',
            'MailpieceShape' => 'Parcel'
        ],
        'label_image_params' => [
            'rotate' => '90'
        ],
        'label_watermark_params' => [
            'gravity' => 'SouthWest',
            'dx' => 50,
            'dy' => 920,
        ],
        'weight_limit' => '0-70',
        'weight_limit_unit' => 'lb',
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<108',
        'dimension_limit_unit' => 'in',
        'international_channel' => true,
        'tracking_url' => $trackingUrl,
    ]
];
