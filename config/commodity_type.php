<?php

// 货物类型配置
// 长宽高上下限都是：大于最小值，小于等于最大值
// 重量：单位g; 长宽高单位cm

return [
    [
        'sku_type' => '标准件',
        'short_name' => 'T_Standard',
        'weight' => [0, 10000],
        'length' => [0, 50],
        'width' => [0, 40],
        'height' => [0, 25]
    ],
    [
        'sku_type' => '大件',
        'short_name' => 'T_Bigger',
        'weight' => [10000, 55000],
        'length' => [50, 200],
        'width' => [40, 150],
        'height' => [25, 100]
    ],
    [
        'sku_type' => '超大件',
        'short_name' => 'T_Huge',
        'weight' => [55000, 9999999],
        'length' => [200, 9999],
        'width' => [150, 9999],
        'height' => [100, 9999]
    ]
];
