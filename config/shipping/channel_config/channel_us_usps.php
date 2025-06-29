<?php

// @codingStandardsIgnoreStart
// $uspsWatermarkParams = [
//     'g' => 'ne',
//     'x' => '46',
//     'y' => '582'
// ];
$uspsWatermarkParams = [
    'g' => 'ne',
    'x' => '-5',
    'y' => '140'
];

$trackingUrl = 'https://tools.usps.com/go/TrackConfirmAction?tLabels=';

return [
    'USPS_FC_PACKAGE' => [
        'name' => 'United State Postal Service',
        'chinese_name' => '美国邮政小包',
        'english_name' => 'USPS First Class (Package)',
        'weight_limit' => '0-453.308',
        'weight_limit_unit' => 'g',
        'length_limit' => '<34',
        'width_limit' => '<17',
        'height_limit' => '<17',
        'api' => 'kcl_usps',
        // 'api' => 'endicia',
        // 'api' => 'ck1_usps',
        'api_params' => [
            // 'MailClass' => 'First', // endicia
            // 'MailpieceShape' => 'Parcel'

            'Service' => [ // 开仓了
                'Code' => [
                    ['eVS PriorityMail'], // >=455g
                    ['eVS FirstClass'] // <455g
                ]
            ],

            // 'Service' => [
            //     'Code' => 'ULU' // 出口易
            // ],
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
        'label_watermark_params' => $uspsWatermarkParams,
        'zone_table' => 'usps_zone',
        'use_warehouse_zone' => 'true',
        'price_table' => 'usps_fc_pkg',
        'price_table_weight_unit' => 'oz',
        'outbound_channel' => true,
        'tracking_url' => $trackingUrl,
        'disabled' => true,
        'enabled_parameters' => [
            'api_params',
            'disabled',
            'height_limit',
            'label_watermark_params',
            'length_limit',
            'outbound_channel',
            'price_table',
            'price_table_weight_unit',
            'tracking_url',
            'use_warehouse_zone',
            'weight_limit',
            'weight_limit_unit',
            'width_limit',
            'zone_table',
        ],
    ],
    'USPS_PM' => [
        'name' => 'USPS Priority Mail',
        'chinese_name' => '美国邮政大包',
        'english_name' => 'USPS Priority Mail',
        'weight_limit' => '0-31751.465',
        'weight_limit_unit' => 'g',
        'api' => 'kcl_usps',
        // 'api' => 'endicia',
        // 'api' => 'ck1_usps',
        'api_params' => [
            // 'MailClass' => 'Priority', // endicia
            // 'MailpieceShape' => 'Parcel'

            'Service' => [ // 开仓了
                'Code' => [
                    ['eVS PriorityMail'], // >=455g
                    ['eVS FirstClass'] // <455g
                ]
            ],

            // 'Service' => [
            //     'Code' => 'ULU' // 出口易
            // ],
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
        'label_watermark_params' => $uspsWatermarkParams,
        'zone_table' => 'usps_zone',
        'use_warehouse_zone' => 'true',
        'price_table' => 'usps_pm',
        'price_table_weight_unit' => 'lb',
        'vol_weight_parameter' => 5000,
        //燃油附加费比例
        'fule_rate' => 0.21,
        //服务费比例
        // 2024-2-22注释，https://github.com/zipto/backend-app/issues/2288
//        'service_charge_rate' => 0.25,
        'dimension_equation' => 'L+2(W+H)',
        'dimension_limit' => '<274.32',
        'dimension_limit_unit' => 'cm',
        'outbound_channel' => true,
        'tracking_url' => $trackingUrl,
        'disabled' => true,
        'enabled_parameters' => [
            'api_params',
            'dimension_equation',
            'dimension_limit',
            'dimension_limit_unit',
            'disabled',
            'fule_rate',
            'label_watermark_params',
            'outbound_channel',
            'price_table',
            'price_table_weight_unit',
            'tracking_url',
            'use_warehouse_zone',
            'vol_weight_parameter',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ],
    ],
    'USPS_PM_FR_LB' => [
        'name' => 'United State Postal Service',
        'chinese_name' => '美国邮政PM大号盒子',
        'english_name' => 'USPS Priority Mail Flat Rate Large Box',
        'weight_limit' => '0-31751.465',
        'weight_limit_unit' => 'g',
        'api' => 'endicia',
        'api_params' => [
            'MailClass' => 'Priority',
            'MailpieceShape' => 'LargeFlatRateBox'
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
        'label_watermark_params' => $uspsWatermarkParams,
        'zone_table' => 'usps_zone',
        'use_warehouse_zone' => 'true',
        'price_table' => 'usps_pm',
        'price' => 17.05,
        'tracking_url' => $trackingUrl,
        'disabled' => true,
        'enabled_parameters' => [
            'api_params',
            'disabled',
            'label_watermark_params',
            'price',
            'price_table',
            'tracking_url',
            'use_warehouse_zone',
            'weight_limit',
            'weight_limit_unit',
            'zone_table',
        ],
    ]
];
// @codingStandardsIgnoreEnd
