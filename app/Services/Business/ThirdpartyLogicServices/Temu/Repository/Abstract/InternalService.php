<?php

namespace App\Services\Business\ThirdpartyLogicServices\Temu\Repository\Abstract;

use App\BulkOutboundOrder;
use App\InboundOrder;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\Business\ThirdpartyLogicServices\Temu\Repository\Business\BulkOutboundOrderService;
use App\Services\Business\ThirdpartyLogicServices\Temu\Repository\Business\OutboundOrderService;
use App\Services\Business\ThirdpartyLogicServices\Temu\Repository\Business\ReturnOrderService;
use App\Services\Business\ThirdpartyLogicServices\Temu\Repository\Business\WarehouseEntryService;

abstract class InternalService
{
    public const SERVICE_MAP = [
        ReturnOrder::class => ReturnOrderService::class,
        InboundOrder::class => WarehouseEntryService::class,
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
