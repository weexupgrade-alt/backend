<?php


// phpcs:ignoreFile
use App\OutboundOrderPickingBatch;
use App\OutboundOrder;

return [
    'types' => [
        OutboundOrder::class => [
            'name'=>'bulk_order',   //定义一个简洁的type name，用来分离类名称的依赖性，并控制id的构成和长度
            'fields' => [   //定义该类会增加的缓存字段，并配置其特性
            ]
        ],
        OutboundOrderPickingBatch::class => [
            'name'=>'batch_orders',
            'fields' => [
                OutboundOrderPickingBatch::CACHE_FIELD_ORDER_ITEMS_COUNT=>[
                    'mapFieldNum'=>3
                ],
            ]
        ],
    ]
];

