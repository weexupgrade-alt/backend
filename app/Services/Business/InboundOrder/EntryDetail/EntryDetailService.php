<?php

namespace App\Services\Business\InboundOrder\EntryDetail;

use App\Services\Business\InboundOrder\EntryDetail\Logic\ClientEntryDetailService;
use App\Services\Business\InboundOrder\EntryDetail\Logic\AdminEntryDetailService;

class EntryDetailService
{
    public static array $serviceMap = [
        'client_entry_detail' => ClientEntryDetailService::class,
        'admin_entry_detail' => AdminEntryDetailService::class,
    ];

    public static function getService(string $type, array $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
