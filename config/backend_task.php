<?php

use App\Services\BackendTask\BTaskOutboundOrdersConfirm;

return [
    'types' => [
        BTaskOutboundOrdersConfirm::TYPE => [
            'class' => BTaskOutboundOrdersConfirm::class,
        ],
    ]
];

