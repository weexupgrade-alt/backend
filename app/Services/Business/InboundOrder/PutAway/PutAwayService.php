<?php

namespace App\Services\Business\InboundOrder\PutAway;

use App\Services\Business\InboundOrder\PutAway\Logic\CommodityPutAwayService;
use App\Services\Business\InboundOrder\PutAway\Logic\InboundPutAwayService;
use App\Services\Business\InboundOrder\PutAway\Logic\InboundTransportPutAwayService;
use App\Services\Business\InboundOrder\PutAway\Logic\PdaPutAwayService;
use App\Services\Business\InboundOrder\PutAway\Logic\ReturnOrderPutAwayService;
use App\Services\Business\InboundOrder\PutAway\Logic\ReturnPlanBatchPutAwayService;
use App\Services\Business\InboundOrder\PutAway\Logic\ReturnPlanPutAwayService;

class PutAwayService
{
    public static array $serviceMap = [
        'inbound_put_away' => InboundPutAwayService::class,
        'inbound_transport_put_away' => InboundTransportPutAwayService::class,
        'return_order_put_away' => ReturnOrderPutAwayService::class,
        'return_plan_put_away' => ReturnPlanPutAwayService::class,
        'return_plan_batch_put_away' => ReturnPlanBatchPutAwayService::class,
        'commodity' => CommodityPutAwayService::class,
        'pda_put_away' => PdaPutAwayService::class,
    ];

    public static function getService($type, $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
