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
                '运输方式' => 'delivery',
                '备注' => 'remark',
                '发件人' => 'sender',
                '地址' => 'address',
                '邮编' => 'zipCode',
                '联系方式' => 'contact',
                '总箱数' => 'boxes_count',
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
