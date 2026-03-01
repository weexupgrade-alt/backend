<?php

namespace App\Services\Business\InboundOrder\ShelvesStorage;

use App\Services\Business\InboundOrder\ShelvesStorage\Logic\ShelvesForCommodityService;
use App\Services\Business\InboundOrder\ShelvesStorage\Logic\ShelvesForInboundOrderRemainingCommodityService;
use App\Services\Business\InboundOrder\ShelvesStorage\Logic\ShelvesForLargeVolumeService;
use App\Services\Business\InboundOrder\ShelvesStorage\Logic\ShelvesForStockTakeService;
use App\Services\Business\InboundOrder\ShelvesStorage\Logic\ShelvesForWebMixService;

class ShelvesStorageService
{
    public static array $serviceMap = [
        'mix' => ShelvesForWebMixService::class,
        // 根据指定产品进行储位推荐
        'commodity' => ShelvesForCommodityService::class,
        // 根据清点单进行储位推荐
        'stocktake' => ShelvesForStockTakeService::class,
        // 针对指定头程， 指定产品剩余未上架数量的储位推荐
        'inbound_order_remaining_commodity' => ShelvesForInboundOrderRemainingCommodityService::class,
        // 超大储位推荐
        'large_volume' => ShelvesForLargeVolumeService::class,
    ];

    public static function getService($type, $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
