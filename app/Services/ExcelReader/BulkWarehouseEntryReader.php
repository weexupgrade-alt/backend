<?php

namespace App\Services\ExcelReader;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;

class BulkWarehouseEntryReader extends WarehouseEntryReader
{
    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '运单号' => 'trackingNumber',
                '仓库代码' => 'warehouse_id',
                '是否至美通承运' => 'is_official_shipper',
                '发货类型' => 'entry_type',
                '备注' => 'remark',
                'SKU' => 'SKU',
                '数量' => 'count',
                '箱号' => 'box_id',
                '是否转运' => 'is_transport',
            ];

            return $map[$value] ?? null;
        });
    }

    public function newEntry()
    {
        return BulkWarehouseEntry::class;
    }

    public function commodityQuery()
    {
        return BulkCommodity::query();
    }
}
