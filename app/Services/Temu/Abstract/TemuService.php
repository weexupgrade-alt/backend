<?php

namespace App\Services\Temu\Abstract;

use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryEntries;
use App\Models\Temu\TemuQueryReturnOrder;
use App\Services\Temu\Business\TemuQueryBatchOrderService;
use App\Services\Temu\Business\TemuQueryBulkBatchOrderService;
use App\Services\Temu\Business\TemuQueryEntryService;
use App\Services\Temu\Business\TemuQueryReturnOrderService;

abstract class TemuService
{
    public const SERVICE_MAP = [
        TemuQueryEntries::class => TemuQueryEntryService::class,
        TemuQueryReturnOrder::class => TemuQueryReturnOrderService::class,
        TemuQueryBatchOrder::class => TemuQueryBatchOrderService::class,
        TemuQueryBulkBatchOrder::class => TemuQueryBulkBatchOrderService::class,
    ];

    public static function getService($type)
    {
        if (isset(static::SERVICE_MAP[$type])) {
            $serviceName = static::SERVICE_MAP[$type];
            return new $serviceName();
        }
    }
}
