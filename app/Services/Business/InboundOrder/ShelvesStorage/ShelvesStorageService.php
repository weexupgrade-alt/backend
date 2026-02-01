<?php

namespace App\Services\Business\InboundOrder\ShelvesStorage;

use App\Services\Business\InboundOrder\ShelvesStorage\Logic\ShelvesForCommodityService;
use App\Services\Business\InboundOrder\ShelvesStorage\Logic\ShelvesForInboundOrderRemainingCommodityService;
use App\Services\Business\InboundOrder\ShelvesStorage\Logic\ShelvesForStockTakeService;
use App\Services\Business\InboundOrder\ShelvesStorage\Logic\ShelvesForWebMixService;

class ShelvesStorageService
{
    public static array $serviceMap = [
        'mix' => ShelvesForWebMixService::class,
        'commodity' => ShelvesForCommodityService::class,
        'stocktake' => ShelvesForStockTakeService::class,
        'inbound_order_remaining_commodity' => ShelvesForInboundOrderRemainingCommodityService::class,
    ];

    public static function getService($type, $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
