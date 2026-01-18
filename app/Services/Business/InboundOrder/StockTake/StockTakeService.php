<?php

namespace App\Services\Business\InboundOrder\StockTake;

use App\InboundOrderStocktake;
use App\Services\Business\InboundOrder\StockTake\Logic\InboundOrderStockTakeService;
use App\Services\Business\InboundOrder\StockTake\Logic\InboundTransportStockTakeService;
use App\Services\Business\InboundOrder\StockTake\Logic\ReturnOrderStockTakeService;
use App\Services\Business\InboundOrder\StockTake\Logic\ReturnPlanStockTakeService;

class StockTakeService
{
    public static array $serviceMap = [
        InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES => InboundOrderStockTakeService::class,
        InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT => InboundOrderStockTakeService::class,
        InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT => InboundTransportStockTakeService::class,
        InboundOrderStocktake::SOURCE_TYPE_RETURN_ORDER => ReturnOrderStockTakeService::class,
        InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN => ReturnPlanStockTakeService::class
    ];

    public static function getService($type, $data)
    {
        $type = $data['source_type'];
        return new self::$serviceMap[$type]($data);
    }
}
