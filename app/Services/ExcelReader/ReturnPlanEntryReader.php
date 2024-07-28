<?php

namespace App\Services\ExcelReader;

use App\BulkCommodity;
use App\Helper;
use App\ReturnPlanEntryBox;
use App\Warehouse;
use App\ReturnPlanEntry;
use App\Exceptions\LogicException;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class ReturnPlanEntryReader extends DefaultValueBinder implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $returnPlanEntry = null;

    private $isTruck = false;
    private $truckTrackingCount = 0;

    private $isCheckRepair = false;
    private $checkRepairSKUCount = 0;

    private $rowsCount = 0;

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '仓库代码' => 'warehouse_id',
                '是否为卡车发货' => 'is_truck',
                '是否为维修检测' => 'is_check_repair',
                '备注' => 'remark',
                '总箱数' => 'boxes_count',
                '发件人' => 'sender',
                '地址' => 'address',
                '邮编' => 'zipCode',
                '联系方式' => 'contact',
                '运单号' => 'trackingNumber',
                '产品条码' => 'barCode',
                '数量' => 'count',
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


    public function newEntry()
    {
        return ReturnPlanEntry::class;
    }

    public function commodityQuery()
    {
        return BulkCommodity::query();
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

        if (!empty($row['is_truck']) && !empty($row['is_check_repair'])) {
            $row['user_id'] = \Auth::user()->id;
            $row['warehouse_id'] = Warehouse::byCode($row['warehouse_id'])->id;

            $this->isTruck = $row['is_truck'] = ($row['is_truck'] == '是') ? true : false;
            $this->isCheckRepair = $row['is_check_repair'] = ($row['is_check_repair'] == '是') ? true : false;

            if ($this->isCheckRepair && !\Auth::user()->can_use_check_repair) {
                throw new LogicException("Line: $rowIndex 无维修检测业务权限，请联系客服开通");
            }

            $modelName = $this->newEntry();
            $this->returnPlanEntry = new $modelName($row);
            $this->returnPlanEntry->save();
        }

        if ($this->isTruck) {
            $this->truckTrackingCount++;
            if ($this->truckTrackingCount > 1) {
                throw new LogicException("Line: $rowIndex 卡车退仓计划仅能包含一个运单号");
            }
        }

        $boxData = [
            'boxId' => $rowIndex,
            'trackingNumber' => Helper::removeBlank($row['trackingNumber']),
        ];

        $validate = Validator::make($boxData, ReturnPlanEntryBox::$rules);
        if ($validate->fails()) {
            throw new LogicException("运单号：{$boxData['trackingNumber']}重复，请检查");
        }
        $box = $this->returnPlanEntry->boxes()->create($boxData);

        $commodity = $this->commodityQuery()
            ->withoutDisabled()
            ->where('barCode', $row['barCode'])
            ->where('user_id', \Auth::user()->id)
            ->first();

        if (!$commodity) {
            throw new LogicException("Line: $rowIndex 条码为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传");
        }

        // throw new LogicException('维修检测退仓计划每箱货物有且只能有一种SKU');
        if ($this->isCheckRepair && !$commodity->image) {
            throw new LogicException("Line: $rowIndex 维修检测退仓计划每箱货物都必须包含图片，请补充条码 {$row['barCode']} 的图片");
        }

        $box->items()->create([
            'commodity_id' => $commodity->id,
            'count' => $row['count']
        ]);
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }
}
