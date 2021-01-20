<?php

namespace App\Services\ExcelReader;

use App\Commodity;
use App\Warehouse;
use App\WarehouseEntry;
use LogicException;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class WarehouseEntryReader extends DefaultValueBinder implements OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $warehouseEntry = null;
    private $rowsCount = 0;

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '运单号' => 'trackingNumber',
                '仓库代码' => 'warehouse_id',
                '运输方式' => 'delivery',
                '备注' => 'remark',
                '发件人' => 'sender',
                '地址' => 'address',
                '邮编' => 'zipCode',
                '联系方式' => 'contact',
                '总箱数' => 'boxes_count',
                'SKU' => 'SKU',
                '数量' => 'count',
                '箱号' => 'box_id',
            ];

            return $map[$value] ?? null;
        });
    }

    public function newEntry()
    {
        return WarehouseEntry::class;
    }

    public function commodityQuery()
    {
        return Commodity::query();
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

        if (!empty($row['trackingNumber'])) {
            if (!isset($row['warehouse_id'])) {
                throw new LogicException("Line: $rowIndex 仓库编号必填，如IL1");
            }

            $row['user_id'] = \Auth::user()->id;
            $row['warehouse_id'] = Warehouse::byCode($row['warehouse_id'])->id;

            $modelName = $this->newEntry();
            $this->warehouseEntry = new $modelName($row);

            if (static::class == BulkWarehouseEntryReader::class) {
                $isTransport = isset($row['is_transport']) ? !!$row['is_transport'] : false;
                $this->warehouseEntry->is_transport = $isTransport;
            }

            $this->warehouseEntry->save();
        }

        if (!$this->warehouseEntry) {
            throw new LogicException("Line: $rowIndex 上传数据有误，请检查后重新上传");
        }

        $boxId = isset($row['box_id']) ? $row['box_id'] : $rowIndex;
        $box = $this->warehouseEntry->boxes()->updateOrCreate(['boxId' => $boxId], ['boxId' => $boxId]);

        $commodity = $this->commodityQuery()
            ->withoutDisabled()
            ->where('SKU', $row['SKU'])
            ->where('user_id', \Auth::user()->id)
            ->orderBy('id', 'asc')
            ->first();

        if (!$commodity) {
            throw new LogicException("Line: $rowIndex SKU为「" . $row['SKU'] . "」的产品不存在, 请检查后重新上传");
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
