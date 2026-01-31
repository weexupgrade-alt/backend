<?php

namespace App\Services\Business\OutboundOrder\Charge;

use App\Services\Business\OutboundOrder\Charge\Logic\ChargeOutboundOrderService as ChargeLogicService;

class ChargeOutboundOrderService
{
    public static array $serviceMap = [
        'charge_outbound_order' => ChargeLogicService::class,
    ];

    public static function getService($type, $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
