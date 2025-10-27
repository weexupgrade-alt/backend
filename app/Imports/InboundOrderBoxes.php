<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

/**
 * @package App\Imports
 * 用于入库单批量导入装箱单
 */
class InboundOrderBoxes implements ToCollection
{
    /**
     * @param Collection $collection
     */
    public function collection(Collection $collection)
    {
        // 这个方法为空，因为我们直接使用 Excel::toArray() 来获取数据
        // 这个类只是为了满足 Excel::toArray() 的参数要求
    }
}
