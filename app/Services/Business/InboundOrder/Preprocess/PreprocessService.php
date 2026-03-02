<?php

namespace App\Services\Business\InboundOrder\Preprocess;

use App\Services\Business\InboundOrder\Preprocess\Logic\BindBoxTrackingService;
use App\Services\Business\InboundOrder\Preprocess\Logic\ReceivedBoxesService;

class PreprocessService
{
    public static array $serviceMap = [
        'bind_box_tracking' => BindBoxTrackingService::class,
        'received_boxes' => ReceivedBoxesService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
