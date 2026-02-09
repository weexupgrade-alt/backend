<?php

namespace App\Services\Business\OutboundOrder\Scan;

use App\Services\Business\OutboundOrder\Scan\Logic\ScanOutboundOrderService as ScanLogicService;

class ScanOutboundOrderService
{
    public static array $serviceMap = [
        'scan_outbound_order' => ScanLogicService::class,
    ];

    public static function getService($type, $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
