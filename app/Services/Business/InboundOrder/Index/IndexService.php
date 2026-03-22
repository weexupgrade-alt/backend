<?php

namespace App\Services\Business\InboundOrder\Index;

use App\Services\Business\InboundOrder\Index\Logic\AdminIndexService;
use App\Services\Business\InboundOrder\Index\Logic\ClientIndexService;

class IndexService
{
    public static array $serviceMap = [
        'client_index' => ClientIndexService::class,
        'admin_index' => AdminIndexService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
