<?php

namespace App\Services\Business\InboundOrder\PutAway;

use App\Services\Business\InboundOrder\PutAway\Logic\InboundPutAwayService;
use App\Services\Business\InboundOrder\PutAway\Logic\InboundTransportPutAwayService;
use App\Services\Business\InboundOrder\PutAway\Logic\ReturnOrderPutAwayService;

class PutAwayService
{
    public static array $serviceMap = [
        'inbound_put_away' => InboundPutAwayService::class,
        'inbound_transport_put_away' => InboundTransportPutAwayService::class,
        'return_order' => ReturnOrderPutAwayService::class,
    ];

    public static function getService($type, $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
