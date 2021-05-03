<?php

namespace App\Services\ExcelReader;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;

class MutipleSheetReader implements WithMultipleSheets, SkipsUnknownSheets
{
    private $importer;

    public function __construct($importer)
    {
        $this->importer = $importer;
    }

    public function sheets(): array
    {
        return [
            '实际填写上传页' => $this->importer,
        ];
    }

    public function onUnknownSheet($sheetName)
    {
        \Log::info('Sheet ' . $sheetName . ' skipped...');
    }
}
