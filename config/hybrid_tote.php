<?php

/**
 * 混合拣货扫描料箱编号配置
 */

return [
    'scanable_all' => [ // 可用于扫描的料箱编号(正则表达式)
        '/^T\d{3}$/', // T001-T999
        '/^X[1|3|6|9]\d{3}$/', // X0000-X9999
        '/^P3\d{3}[1-3]$/', // P30011-P30013...P39991-P39993
        '/^P6\d{3}[1-6]$/', // P60011-P60016...P69991-P69996
        '/^P9\d{3}[1-9]$/', // P90011-P90019...P99991-P99999
    ],
    'scanable_tote' => [ // 可用于扫描的料箱编号(正则表达式)
        '/^T\d{3}$/', // T001-T999
        '/^X[1|3|6|9]\d{3}$/', // X0000-X9999
    ],
    'scanable_tote_bin' => [ // 可用于扫描的料箱编号(正则表达式)
        '/^P3\d{3}[1-3]$/', // P30011-P30013...P39991-P39993
        '/^P6\d{3}[1-6]$/', // P60011-P60016...P69991-P69996
        '/^P9\d{3}[1-9]$/', // P90011-P90019...P99991-P99999
    ],
    'job_method_tote_types' => [ //作业方式对应料箱
        'SINGLE' => [
            'X1'
        ],
        'STANDARD' => [
            'X9',
            'X6',
            'X3'
        ]
    ],
    'general_tote_type' => 'T',
    'tote_types' => [ //料箱类型
        'T' => [
            "name" => "单格料箱",
            "compatible" => [
                "T",
                "X1",
                "X3",
                "X6",
                "X9"
            ],
            "dynamic_jobs" => false,
            "outer_length" => 64.77,
            "outer_width" => 46.99,
            "outer_height" => 59.69,
            "bin_count" => 1,
            "inner_length" => 63.50,
            "inner_width" => 45.72,
            "inner_height" => 58.42,
        ],
        'X1' => [
            "name" => "单格料箱",
            "compatible" => [
                "X1"
            ],
            "dynamic_jobs" => true, // 动态任务数量
            "outer_length" => 64.77,
            "outer_width" => 46.99,
            "outer_height" => 59.69,
            "bin_count" => 1,
            "inner_length" => 63.50,
            "inner_width" => 45.72,
            "inner_height" => 58.42,
        ],
        'X3' => [
            "name" => "三格料箱",
            "compatible" => [
                "X3",
                "X6",
                "X9"
            ],
            "dynamic_jobs" => false,
            "outer_length" => 45.72,
            "outer_width" => 41.91,
            "outer_height" => 83.82,
            "bin_count" => 3,
            "inner_length" => 43.49,
            "inner_width" => 37.46,
            "inner_height" => 26.03,
        ],
        'X6' => [
            "name" => "六格料箱",
            "compatible" => [
                "X6",
                "X9"
            ],
            "dynamic_jobs" => false,
            "outer_length" => 45.72,
            "outer_width" => 41.91,
            "outer_height" => 83.82,
            "bin_count" => 6,
            "inner_length" => 43.49,
            "inner_width" => 18.54,
            "inner_height" => 26.03,
        ],
        'X9' => [
            "name" => "九格料箱",
            "compatible" => [
                "X9"
            ],
            "dynamic_jobs" => false,
            "outer_length" => 45.72,
            "outer_width" => 41.91,
            "outer_height" => 83.82,
            "bin_count" => 9,
            "inner_length" => 43.49,
            "inner_width" => 12.44,
            "inner_height" => 26.03,
        ]
    ],
];
