<?php

namespace App\Services\ExcelWriter;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStartRow;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

class UploadFileCompleteStockTakeImport implements ToCollection, WithStartRow, WithMultipleSheets
{
    public $entryId = null;
    public $parsedData = [];

    public function startRow(): int
    {
        return 1; // 读取整个工作表（包括第一行）
    }

    public function sheets(): array
    {
        return [
            0 => $this // 只处理第一个sheet
        ];
    }

    /** @psalm-suppress all */
    public function collection(Collection $rows)
    {
        // 1. 获取头程单号 (E1)
        $this->entryId = $rows->first()->get(4); // E 列索引是 5

        // 2. 从第3行开始处理数据
        foreach ($rows->slice(2) as $row) { // 跳过前两行（索引0和1）
            // 跳过空行（SKU为空）
            if (empty($row[1])) {
                continue;
            }

            // 处理尺寸字段
            $dimensionParts = explode('*', $row[4] ?? '');
            $length = $dimensionParts[0] ?? 0;
            $width = $dimensionParts[1] ?? 0;
            $height = $dimensionParts[2] ?? 0;

            // 添加到结果集
            $this->parsedData[] = [
                'sku'               => $row[1] ?? '',
                'count'     => intval($row[2] ?? 0),
//                'expected_quantity' => intval($row[3] ?? 0),
                'length'            => floatval($length),
                'width'             => floatval($width),
                'height'            => floatval($height),
                'weight'            => floatval($row[5] ?? 0),
            ];
        }
    }
}
