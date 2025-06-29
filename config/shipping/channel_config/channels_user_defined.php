<?php

// @codingStandardsIgnoreStart
return [
    'PAC_SS' => [
        'name' => 'PAC Special Service',
        'chinese_name' => '自选特殊渠道',
        'english_name' => 'PAC Special Service',
        'api' => 'void',
        'outbound_channel' => true,
        'return_channel' => true,
        'domestic_channel' => true,
        'international_channel' => true,
        'label_watermark_params' => [
            'g' => 'sw'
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
        'enabled_parameters' => [
            'domestic_channel',
            'international_channel',
            'label_watermark_params',
            'outbound_channel',
            'return_channel',
        ]
    ]
];
// @codingStandardsIgnoreEnd
