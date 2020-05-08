<?php

return [
    \App\Commodity::class => [
        'columns' => [
            'SKU', 'declareChineseName', 'declareEnglishName', 'description', 'declareValue', 'weight', 'length', 'width', 'height',
            'hsCode', 'hasBattery', 'platformSKU'
        ],
        'rules' => [
            'hasBattery' => function($value) {
                if($value == '是') {
                    return true;
                }else if($value == '否') {
                    return false;
                }else {
                    throw new \App\Exceptions\LogicException('是否带电池，请填写 是 或 否');
                }
            }
        ]
    ],
    \App\BulkCommodity::class => [
        'columns' => [
            'barCode', 'SKU', 'declareChineseName', 'declareEnglishName', 'description', 'declareValue', 'weight', 'length', 'width', 'height',
            'hsCode', 'hasBattery', 'platformSKU'
        ],
        'rules' => [
            'hasBattery' => function($value) {
                if($value == '是') {
                    return true;
                }else if($value == '否') {
                    return false;
                }else {
                    throw new \App\Exceptions\LogicException('是否带电池，请填写 是 或 否');
                }
            }
        ]
    ],
];