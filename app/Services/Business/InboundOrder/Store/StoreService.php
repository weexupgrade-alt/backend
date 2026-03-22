<?php

namespace App\Services\Business\InboundOrder\Store;

use App\Services\Business\InboundOrder\Store\Logic\InboundOrderStoreService;

class StoreService
{
    public static array $serviceMap = [
        'inbound_order' => InboundOrderStoreService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
