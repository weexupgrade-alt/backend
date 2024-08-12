<?php

namespace App\Services\Internal\Abstract;

use App\ReturnOrder;
use App\Services\Internal\Business\ReturnOrderService;
use App\Services\Internal\Business\WarehouseEntryService;
use App\WarehouseEntry;

abstract class InternalService
{
    public const SERVICE_MAP = [
        ReturnOrder::class => ReturnOrderService::class,
        WarehouseEntry::class => WarehouseEntryService::class
    ];

    public static function getService($type)
    {
        if (isset(static::SERVICE_MAP[$type])) {
            $serviceName = static::SERVICE_MAP[$type];
            return new $serviceName();
        }
    }
}
