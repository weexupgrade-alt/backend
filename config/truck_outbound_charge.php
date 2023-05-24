<?php

/**
 * 卡车子母单收费明细项
 * warehouse_id => []
 */

return [
    'default' => [
        [
            'name' => 'UNLOADING',
            'chinese_name' => '卸柜费',
            'price' => 500,
            'amount' => 1,
            'unit' => '次',
            'final_price' => 0,
            'note' => '根据柜型确定',
        ],
        [
            'name' => 'SHIPPING',
            'chinese_name' => '运费',
            'price' => 0,
            'amount' => 0,
            'unit' => '次',
            'final_price' => 0,
            'note' => '',
        ],
        [
            'name' => 'PICKUP_SELF',
            'chinese_name' => '自提费',
            'price' => 0,
            'amount' => 0,
            'unit' => '次',
            'final_price' => 0,
            'note' => '',
        ],
        [
            'name' => 'CHANGE_BARCODE',
            'chinese_name' => '换标费',
            'price' => 2,
            'amount' => 0,
            'unit' => '片',
            'final_price' => 0,
            'note' => '',
        ],
        [
            'name' => 'STORAGE',
            'chinese_name' => '仓储费',
            'price' => 0.7,
            'amount' => 0,
            'unit' => '卡板',
            'final_price' => 0,
            'note' => '',
        ],
    ],
    '1' => [
        [
            'name' => 'UNLOADING',
            'chinese_name' => '卸柜费',
            'price' => 1000,
            'amount' => 1,
            'unit' => '次',
            'final_price' => 0,
            'note' => '根据柜型确定',
        ],
    ]
];
