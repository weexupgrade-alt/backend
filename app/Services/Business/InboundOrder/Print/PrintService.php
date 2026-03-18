<?php

namespace App\Services\Business\InboundOrder\Print;

use App\Services\Business\InboundOrder\Print\Logic\ClientPrintService;
use App\Services\Business\InboundOrder\Print\Logic\AdminPrintService;

class PrintService
{
    public static array $serviceMap = [
        'client_print' => ClientPrintService::class,
        'admin_print' => AdminPrintService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
