<?php

use App\BatchOutboundOrder;
use App\BulkOutboundOrder;

return [
    // mapFieldNum=对应table的几个预留字段：field1，field2, etc.. 其中有不同的数据类型
    'types' => [
        BulkOutboundOrder::class => [
            'name'=>'bulk_order',
            'fields' => [
                BulkOutboundOrder::CACHE_FIELD_TRACKINGS=>[
                    'mapFieldNum'=>1
                ],
                BulkOutboundOrder::CACHE_FIELD_COMMODITIES=>[
                    'mapFieldNum'=>3
                ],
            ]
        ],
        BatchOutboundOrder::class => [
            'name'=>'batch_orders',
            'fields' => [
                BatchOutboundOrder::CACHE_FIELD_ORDER_ITEMS_COUNT=>[
                    'mapFieldNum'=>3
                ],
            ]
        ],
    ]
];

