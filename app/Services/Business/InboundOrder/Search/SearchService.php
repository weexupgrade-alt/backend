<?php

namespace App\Services\Business\InboundOrder\Search;

use App\Services\Business\InboundOrder\Search\Logic\AdminSearchService;

class SearchService
{
    public static array $serviceMap = [
        'admin_search' => AdminSearchService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
