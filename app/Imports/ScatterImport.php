<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

/**
 * Class ScatterImport
 * @package App\Imports
 *
 * 该类用于处理批量产品零星上下架的导入逻辑
 */

class ScatterImport implements ToCollection
{
    /**
    * @param Collection $collection
    */
    public function collection(Collection $collection)
    {
        //
    }
}
