<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service;

use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\WithLimit;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class MutipleSheetReader implements WithMultipleSheets, SkipsUnknownSheets, WithLimit
{
    private $importer;

    public function __construct($importer)
    {
        $this->importer = $importer;
    }

    public function sheets(): array
    {
        return [
            (string)__('async.upload-page') => $this->importer,
        ];
    }

    public function onUnknownSheet($sheetName)
    {
        Log::info('Sheet ' . $sheetName . ' skipped...');
    }

    public function limit(): int
    {
        return 100000; // 限制最多读取 100000 行
    }
}
