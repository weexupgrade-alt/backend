<?php

//@codingStandardsIgnoreStart
return [
    'charge_packages_map' => [
        '入库单' => 'inbound_order',
        '退仓计划' => 'return_plan',
        '退件订单' => 'return_order',
        '出库单' => 'outbound_order',
        '仓储' => 'storage',
        '产品弃置' => 'discard_commodity',
        '自定义计算方法' => 'custom',
    ],
    'filters' => [
        // 列表筛选审核额度
        'review_amount' => [
            0 => [
                'gt' => 0,
                'lte' => 100
            ],
            100 => [
                'gt' => 100.01,
                'lte' => 500
            ],
            500 => [
                'gt' => 500.01,
                'lte' => 99999999
            ]
        ]
    ],
    'reviewers' => [
        '张昊铱',
        '徐益',
        '财务'
    ],
    'review_rule' => [
        'virtual_recharge' => [
            [
                'amount' => [
                    'gt' => 0,
                    'lte' => 99999999
                ],
                'type' => 'user',
                'user_id' => 3,
                'name' => '张昊铱',
            ],
            [
                'amount' => [
                    'gt' => 0,
                    'lte' => 99999999
                ],
                'type' => 'user',
                'user_id' => 6,
                'name' => '徐益',
            ]
        ],
        'refund' => [
            [
                'amount' => [
                    'gt' => 0,
                    'lte' => 100
                ],
                'type' => 'role',
                'role_id' => 15,
                'name' => '财务',

            ],
            [
                'amount' => [
                    'gt' => 0,
                    'lte' => 500
                ],
                'type' => 'user',
                'user_id' => 6,
                'name' => '徐益',
            ],
            [
                'amount' => [
                    'gt' => 0,
                    'lte' => 99999999
                ],
                'type' => 'user',
                'user_id' => 3,
                'name' => '张昊铱',
            ],
        ],
        'surcharge' => [
            [
                'amount' => [
                    'gt' => 0,
                    'lte' => 99999999
                ],
                'type' => 'role',
                'role_id' => 15,
                'name' => '财务',

            ],
        ]
    ]
];
