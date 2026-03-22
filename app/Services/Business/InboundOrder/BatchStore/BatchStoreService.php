<?php

namespace App\Services\Business\InboundOrder\BatchStore;

use App\Services\Business\InboundOrder\BatchStore\Logic\ClientBatchStoreService;

class BatchStoreService
{
    public static array $serviceMap = [
        'client_batch_store' => ClientBatchStoreService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
