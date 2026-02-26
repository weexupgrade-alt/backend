<?php

namespace App\Services\Business\OutboundOrder\Sorting;

use App\Services\Business\OutboundOrder\Sorting\Logic\CreateSortingBatchService;
use App\Services\Business\OutboundOrder\Sorting\Logic\FinishSortingBatchService;

class SortingOutboundOrderService
{
    public static array $serviceMap = [
        'create_sorting_batch' => CreateSortingBatchService::class,
        'finish_sorting_batch' => FinishSortingBatchService::class,
    ];

    public static function getService($type, $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
