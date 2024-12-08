<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

/**
 * @deprecated 已经废弃，实际零星上下架都走的是： BulkScatterImportCommand
 * 所以这个文件 及对应的 Command 是用不到了。
 * 后面根据继明的清理情况来处理这里
 */
class CommodityScatterImport implements ToCollection
{
    /**
    * @param Collection $collection
    */
    public function collection(Collection $collection)
    {
        //
    }
}
