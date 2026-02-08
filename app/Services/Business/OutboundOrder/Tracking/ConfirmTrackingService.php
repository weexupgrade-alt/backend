<?php

namespace App\Services\Business\OutboundOrder\Tracking;

use App\Services\Business\OutboundOrder\Tracking\Logic\ConfirmTrackingService as ConfirmTrackingLogicService;

class ConfirmTrackingService
{
    public static array $serviceMap = [
        'confirm_tracking' => ConfirmTrackingLogicService::class,
    ];

    public static function getService($type, $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
