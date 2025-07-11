<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service;

use App\Models\TruckQueryOrder;
use App\Services\External\GoogleGeoService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class TruckQueryOrderReader extends DefaultValueBinder implements WithColumnLimit, ToCollection, WithHeadingRow, WithCustomValueBinder, WithValidation, SkipsEmptyRows
{
    private $sheetData = [];

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '提货码头*' => 'dock',
                '收货邮编*' => 'zipcode',
                '收货地址*' => 'address',
                '柜型(20GP/40GP/40HQ/45HQ)*' => 'containerStandard',
                '是否危险品(是/否)*' => 'isDangerous',
                'Live/Drop*' => 'liveOrDrop',
                '重量*' => 'weight',
                '货柜数' => 'entryCount',
                '预计到港时间' => 'predictedDeliveryStart',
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

    public function headingRow(): int
    {
        return 3;
    }

    public function bindValue(Cell $cell, $value)
    {
        return parent::bindValue($cell, $value);
    }

    public function collection(Collection $collection)
    {
        foreach ($collection->toArray() as $row) {
            $query = GoogleGeoService::getPostalCode($row['zipcode']);
            $row['dock'] = TruckQueryOrder::matchPiers($row['dock']);
            $row['liveOrDrop'] = strtolower($row['liveOrDrop']);
            $row['isDangerous'] = $row['isDangerous'] == '是';
            $this->sheetData[] = array_merge($row, $query);
        }
    }

    public function rules(): array
    {
        return [
            'dock' => 'required|string|max:255',
            'zipcode' => 'required|regex:/.*/',
            'address' => 'required|string|max:255',
            'containerStandard' => 'required|in:20GP,40GP,40HQ,45HQ',
            'isDangerous' => 'required|in:是,否',
            'liveOrDrop' => 'required|in:live,drop,Live,Drop',
            'weight' => 'required|numeric|between:1000,30000',
            'entryCount' => 'nullable|integer|between:1,10000',
            'predictedDeliveryStart' => 'nullable|date|after_or_equal:now',
        ];
    }

    public function customValidationMessages(): array
    {
        return [
            'weight.between' => '重量必须是数字且在1000-30000之间',
            'entryCount.gt' => '货柜数必须是整数且大于0',
            'predictedDeliveryStart' => '预计到港时间必须晚于当前时间',
        ];
    }

    public function isEmptyWhen(array $row): bool
    {
        // 使用 toModel 模式会跳过此方法
        return (empty($row['dock']) || starts_with($row['dock'], '#'));
    }

    public function getSheetData(): array
    {
        return $this->sheetData;
    }
}
