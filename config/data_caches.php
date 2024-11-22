<?php

use App\OutboundOrderPickingBatch;
use App\BulkOutboundOrder;
use App\OutboundOrder;

return [
    'types' => [
        BulkOutboundOrder::class => [
            'name'=>'bulk_order',   //定义一个简洁的type name，用来分离类名称的依赖性，并控制id的构成和长度
            'fields' => [   //定义该类会增加的缓存字段，并配置其特性
                BulkOutboundOrder::CACHE_FIELD_TRACKINGS=>[
                    'mapFieldNum'=>1    //缓存值保存到data_caches表的第几个预留字段：field1，field2, etc.. 其中有不同的数据类型
                ],
                BulkOutboundOrder::CACHE_FIELD_COMMODITIES=>[
                    'mapFieldNum'=>3
                ],
            ]
        ],

        OutboundOrder::class => [
            'name'=>'bulk_order',   //定义一个简洁的type name，用来分离类名称的依赖性，并控制id的构成和长度
            'fields' => [   //定义该类会增加的缓存字段，并配置其特性
                BulkOutboundOrder::CACHE_FIELD_TRACKINGS=>[
                    'mapFieldNum'=>1    //缓存值保存到data_caches表的第几个预留字段：field1，field2, etc.. 其中有不同的数据类型
                ],
                BulkOutboundOrder::CACHE_FIELD_COMMODITIES=>[
                    'mapFieldNum'=>3
                ],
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

