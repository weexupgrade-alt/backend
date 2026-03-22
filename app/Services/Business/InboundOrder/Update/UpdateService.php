<?php

namespace App\Services\Business\InboundOrder\Update;

use App\Services\Business\InboundOrder\Update\Logic\AdminUpdateService;
use App\Services\Business\InboundOrder\Update\Logic\ClientUpdateService;
use App\Services\Business\InboundOrder\Update\Logic\UpdateBeforeShippingService;

class UpdateService
{
    public static array $serviceMap = [
        'admin_update' => AdminUpdateService::class,
        'client_update' => ClientUpdateService::class,
        'update_before_shipping' => UpdateBeforeShippingService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
