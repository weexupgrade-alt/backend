<?php

// 货物类型配置
// 长宽高上下限都是：大于最小值，小于等于最大值
// 重量：单位g; 长宽高单位cm
return [
    [
        'sku_type' => '小件',
        'short_name' => 'T25',
        'weight' => [0, 450],
        'length' => [0, 25],
        'width' => [0, 20],
        'height' => [0, 2.5]
    ],
    [
        'sku_type' => '中件',
        'short_name' => 'T50',
        'weight' => [450, 6750],
        'length' => [25, 50],
        'width' => [20, 40],
        'height' => [2.5, 25]
    ],
    [
        'sku_type' => '大件',
        'short_name' => 'T120',
        'weight' => [6750, 31500],
        'length' => [50, 120],
        'width' => [40, 100],
        'height' => [25, 80]
    ],
    [
        'sku_type' => '超大件',
        'short_name' => 'T240',
        'weight' => [31500, 40000],
        'length' => [120, 240],
        'width' => [100, 160],
        'height' => [80, 100]
    ],
    [
        'sku_type' => '特大件',
        'short_name' => 'TM',
        'weight' => [40000, 100000],
        'length' => [240, 300],
        'width' => [160, 240],
        'height' => [100, 200]
    ],
];
