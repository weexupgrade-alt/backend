<?php

namespace App\Services\Business\InboundOrder\Update;

use App\Services\Business\InboundOrder\Update\Logic\AdminUpdateService;

class UpdateService
{
    public static array $serviceMap = [
        'admin_update' => AdminUpdateService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
