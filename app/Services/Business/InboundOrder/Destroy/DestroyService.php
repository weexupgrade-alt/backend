<?php

namespace App\Services\Business\InboundOrder\Destroy;

use App\Services\Business\InboundOrder\Destroy\Logic\InboundOrderDestroyService;

class DestroyService
{
    public static array $serviceMap = [
        'inbound_order' => InboundOrderDestroyService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
