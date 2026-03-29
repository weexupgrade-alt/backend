<?php

namespace App\Services\Business\InboundOrder\ChangeState;

use App\Services\Business\InboundOrder\ChangeState\Logic\ClientChangeStateService;
use App\Services\Business\InboundOrder\ChangeState\Logic\AdminInboundOrderChangeStateService;

class ChangeStateService
{
    public static array $serviceMap = [
        'client_change_state' => ClientChangeStateService::class,
        'admin_change_state' => AdminInboundOrderChangeStateService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
