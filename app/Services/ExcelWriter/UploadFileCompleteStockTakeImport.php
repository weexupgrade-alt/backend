<?php

namespace App\Services\ExcelWriter;

use App\Exceptions\LogicException;
use App\Helper;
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
            1 => $this // 只处理第一个sheet
        ];
    }

    /** @psalm-suppress all */
    public function collection(Collection $rows)
    {
        // 1. 获取头程单号 (D1)
        $this->entryId = $rows->first()->get(3);

        // 拿取第二列验证下表头数据
        $columnHeaders = $rows[1];

        // @codingStandardsIgnoreStart
        if (
            $columnHeaders[0] != 'SKU' ||
            $columnHeaders[1] != '实到数量' ||
            $columnHeaders[2] != '应到数量' ||
            $columnHeaders[3] != '尺寸cm' ||
            $columnHeaders[4] != '重量g'
        ) {
            throw new LogicException(
                Helper::trans('excel.upload_file_complete_stock_take_error_column_headers')
            );
        }
        // @codingStandardsIgnoreEnd

        // 2. 从第3行开始处理数据
        foreach ($rows->slice(2) as $row) { // 跳过前两行（索引0和1）
            // 跳过空行（SKU为空）
            if (empty($row[1])) {
                continue;
            }

            // 处理尺寸字段
            $dimensionParts = explode('*', $row[3] ?? '');
            $length = $dimensionParts[0] ?? 0;
            $width = $dimensionParts[1] ?? 0;
            $height = $dimensionParts[2] ?? 0;

            // 添加到结果集
            $this->parsedData[] = [
                'sku'               => $row[0] ?? '',
                'count'     => intval($row[1] ?? 0),
//                'expected_quantity' => intval($row[3] ?? 0),
                'length'            => floatval($length),
                'width'             => floatval($width),
                'height'            => floatval($height),
                'weight'            => floatval($row[4] ?? 0),
            ];
        }
    }
}
