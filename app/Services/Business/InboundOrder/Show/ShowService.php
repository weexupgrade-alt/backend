<?php

namespace App\Services\Business\InboundOrder\Show;

use App\Services\Business\InboundOrder\Show\Logic\AdminShowService;
use App\Services\Business\InboundOrder\Show\Logic\AdminShowOneBoxService;
use App\Services\Business\InboundOrder\Show\Logic\ClientShowService;

class ShowService
{
    public static array $serviceMap = [
        'client_show' => ClientShowService::class,
        'admin_show' => AdminShowService::class,
        'admin_show_one_box' => AdminShowOneBoxService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
