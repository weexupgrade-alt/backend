<?php

namespace App\Services\Business\InboundOrder\BatchStoreBox;

use App\Services\Business\InboundOrder\BatchStoreBox\Logic\ClientBatchStoreBoxService;

class BatchStoreBoxService
{
    public static array $serviceMap = [
        'client_batch_store_box' => ClientBatchStoreBoxService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
