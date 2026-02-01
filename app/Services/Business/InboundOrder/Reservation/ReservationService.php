<?php

namespace App\Services\Business\InboundOrder\Reservation;

use App\Services\Business\InboundOrder\Reservation\Logic\ReservationService as ReservationLogicService;

class ReservationService
{
    public static array $serviceMap = [
        'reservation' => ReservationLogicService::class,
    ];

    public static function getService($type, $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
