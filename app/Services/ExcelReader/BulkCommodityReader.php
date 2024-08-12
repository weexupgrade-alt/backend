<?php

namespace App\Services\ExcelReader;

use App\BulkCommodity;
use App\Exceptions\LogicException;
use App\UniqueCommodity;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class BulkCommodityReader extends DefaultValueBinder implements WithColumnLimit, OnEachRow, WithHeadingRow, WithValidation, WithEvents, WithCustomValueBinder
{
    private $commodity = null;
    private $rowsCount = 0;

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                'SKU' => 'SKU',
                '分类(必选)' => 'categoryName',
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

    /**
     * 限制读取的最大列，优化导入速度
     * @link https://github.com/zipto/backend-app/issues/2853
     * @return string
     */
    public function endColumn(): string
    {
        return 'Z';
    }

    public function bindValue(Cell $cell, $value)
    {
        return parent::bindValue($cell, $value);
    }

    public function onRow(Row $row)
    {
        ++$this->rowsCount;

        $rowIndex = $row->getIndex();
        $row = $row->toArray(null, false, true, $this->endColumn());

        \App\Helper::WriteLog('zipto_reader', json_encode(["class" => static::class, "index" => $rowIndex, "row" => $row]));

        // 必选分类
        if (!isset($row['categoryName'])) {
            throw new LogicException("Line: $rowIndex 分类必选");
        }
        // 找到 categoryName 对应的 category_id
        $system_category = array_column(config('commodity_categories'), 'id', 'chinese_name');
        if (!isset($system_category[$row['categoryName']])) {
            throw new LogicException("Line: $rowIndex 分类错误，请不要改动模板，并从下拉列表中选择分类");
        }
        $row['category_id'] = $system_category[$row['categoryName']];
        unset($row['categoryName']);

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

        // 往「唯一产品」表插入一份
        $this->commodity->refresh();
        $uniqueCommodity = new UniqueCommodity($this->commodity->toArray());
        $uniqueCommodity->id = $this->commodity->id;
        $uniqueCommodity->save();

        // 更新商品的 unique_commodity_id
        $this->commodity->unique_commodity_id = $uniqueCommodity->id;
        $this->commodity->save();
    }

    public function rules(): array
    {
        $rules = BulkCommodity::$rules;
        // 添加 barCode 唯一性校验
        $rules['barCode'][] = Rule::unique((new BulkCommodity())->getTable())->where(function ($query) {
            return $query->where('data_type', 'bulk_commodity');
        });
        // 添加 SKU 唯一性校验
        $rules['SKU'][] = Rule::unique((new BulkCommodity())->getTable())->where(function ($query) {
            return $query->where('data_type', 'bulk_commodity');
        });

        // 因为 category 需要根据中文名字来找到对应的 id，所以这里不需要验证 category_id，交给 onRow() 来处理
        unset($rules['category_id']);
        return $rules;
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
