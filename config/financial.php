<?php

//@codingStandardsIgnoreStart
return [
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
                'user_id' => 2,
                'name' => '张昊铱',
            ],
            [
                'amount' => [
                    'gt' => 0,
                    'lte' => 99999999
                ],
                'type' => 'user',
                'user_id' => 3,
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
                    'gt' => 100,
                    'lte' => 500
                ],
                'type' => 'user',
                'user_id' => 3,
                'name' => '徐益',
            ],
            [
                'amount' => [
                    'gt' => 500,
                    'lte' => 99999999
                ],
                'type' => 'user',
                'user_id' => 2,
                'name' => '张昊铱',
            ],
        ]
    ]
];
