<?php

use App\Services\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\BackendTask\BTaskOutboundOrdersDelete;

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
    ]
];

