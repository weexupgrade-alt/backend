<?php

use App\Services\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\BackendTask\BTaskOutboundOrdersDelete;
use App\Services\BackendTask\BTaskBulkOutboundOrdersDelete;
use App\Services\BackendTask\BTaskBulkOutboundOrdersConfirm;

return [
    'types' => [
        BTaskOutboundOrdersConfirm::TYPE => [
            'class' => BTaskOutboundOrdersConfirm::class,
            'name' => '跨页批量确认订单',
        ],
        BTaskOutboundOrdersDelete::TYPE => [
            'class' => BTaskOutboundOrdersDelete::class,
            'name' => '跨页批量作废订单',
        ],

        BTaskBulkOutboundOrdersConfirm::TYPE => [
            'class' => BTaskBulkOutboundOrdersConfirm::class,
            'name' => '跨页批量确认大宗订单',
        ],
        BTaskBulkOutboundOrdersDelete::TYPE => [
            'class' => BTaskBulkOutboundOrdersDelete::class,
            'name' => '跨页批量作废大宗订单',
        ],

    ]
];

