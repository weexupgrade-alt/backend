<?php

namespace App\Services\ExcelReader;

use App\BulkCommodity;
use App\BulkWarehouseEntry;

class BulkWarehouseEntryReader extends WarehouseEntryReader
{
    public function newEntry()
    {
        return BulkWarehouseEntry::class;
    }

    public function commodityQuery()
    {
        return BulkCommodity::query();
    }
}
