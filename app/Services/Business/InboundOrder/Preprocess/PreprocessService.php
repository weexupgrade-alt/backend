<?php

namespace App\Services\Business\InboundOrder\Preprocess;

use App\Services\Business\InboundOrder\Preprocess\Logic\BindBoxTrackingService;

class PreprocessService
{
    public static array $serviceMap = [
        'bind_box_tracking' => BindBoxTrackingService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
