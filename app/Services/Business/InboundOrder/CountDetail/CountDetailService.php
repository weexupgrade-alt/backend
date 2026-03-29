<?php

namespace App\Services\Business\InboundOrder\CountDetail;

use App\Services\Business\InboundOrder\CountDetail\Logic\ClientCountDetailService;
use App\Services\Business\InboundOrder\CountDetail\Logic\AdminCountDetailService;

class CountDetailService
{
    public static array $serviceMap = [
        'client_count_detail' => ClientCountDetailService::class,
        'admin_count_detail' => AdminCountDetailService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
