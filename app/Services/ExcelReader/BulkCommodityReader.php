<?php

namespace App\Services\ExcelReader;

use App\BulkCommodity;
use App\Exceptions\LogicException;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class BulkCommodityReader extends DefaultValueBinder implements OnEachRow, WithHeadingRow, WithValidation, WithEvents, WithCustomValueBinder
{
    private $commodity = null;
    private $rowsCount = 0;

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                'SKU' => 'SKU',
                '条码' => 'barCode',
                '申报中文名称' => 'declareChineseName',
                '申报英文名称' => 'declareEnglishName',
                '描述' => 'description',
                '申报价值($)' => 'declareValue',
                '重量(g)' => 'weight',
                '长(cm)' => 'length',
                '宽(cm)' => 'width',
                '高(cm)' => 'height',
                '海关编码' => 'hsCode',
                '是否带电池' => 'hasBattery',
                '平台SKU' => 'platformSKU',
            ];
            return $map[$value] ?? null;
        });
    }

    public function bindValue(Cell $cell, $value)
    {
        return parent::bindValue($cell, $value);
    }

    public function onRow(Row $row)
    {
        ++$this->rowsCount;

        $rowIndex = $row->getIndex();
        $row = $row->toArray();

        \App\Helper::WriteLog('zipto_reader', json_encode(["class" => static::class, "index" => $rowIndex, "row" => $row]));

        if (!isset($row['barCode'])) {
            throw new LogicException("Line: $rowIndex 产品条码必填");
        }

        $row['hasBattery'] = ($row['hasBattery'] == '是') ? true : false;
        $row['user_id'] = \Auth::user()->id;
        $row['SKU'] = "" . trim($row['SKU']);
        $row['barCode'] = "" . trim($row['barCode']);

        $validator = Validator::make($row, $this->rules());

        if ($validator->fails()) {
            $error = '';
            foreach ($validator->errors()->all() as $e) {
                $error .= $e . "; \n";
            }
            throw new LogicException("Line: $rowIndex " . $error);
        }

        $this->commodity = new BulkCommodity($row);
        $this->commodity->save();
    }

    public function rules(): array
    {
        return BulkCommodity::$rules;
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }

    public function registerEvents(): array
    {
        return [
            AfterImport::class => function (AfterImport $event) {
                // 异常货物认领
                $this->commodity->fetchReturnPlanEntryError();
            },
        ];
    }
}
