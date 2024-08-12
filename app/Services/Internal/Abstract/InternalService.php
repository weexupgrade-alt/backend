<?php

namespace App\Services\Internal\Abstract;

use App\BulkOutboundOrder;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\Internal\Business\BulkOutboundOrderService;
use App\Services\Internal\Business\OutboundOrderService;
use App\Services\Internal\Business\ReturnOrderService;
use App\Services\Internal\Business\WarehouseEntryService;
use App\WarehouseEntry;

abstract class InternalService
{
    public const SERVICE_MAP = [
        ReturnOrder::class => ReturnOrderService::class,
        WarehouseEntry::class => WarehouseEntryService::class,
        OutboundOrder::class => OutboundOrderService::class,
        BulkOutboundOrder::class => BulkOutboundOrderService::class
    ];

    public static function getService($type)
    {
        if (isset(static::SERVICE_MAP[$type])) {
            $serviceName = static::SERVICE_MAP[$type];
            return new $serviceName();
        }
    }
}
