<?php

namespace App\Services\ExcelReader;

use App\Commodity;
use App\Helper;
use App\Warehouse;
use App\WarehouseEntry;
use App\Exceptions\LogicException;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class WarehouseEntryReader extends DefaultValueBinder implements WithColumnLimit, OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $warehouseEntry = null;
    private $rowsCount = 0;

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '运单号' => 'trackingNumber',
                '仓库代码' => 'warehouse_id',
                '是否至美通承运' => 'is_official_shipper',
                '发货类型' => 'entry_type',
                '备注' => 'remark',
                'SKU' => 'SKU',
                '数量' => 'count',
                '箱号' => 'box_id',
                '是否转运' => 'is_transport',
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

    public function getEntryType($type)
    {
        $type = trim($type);

        if ($type == '整柜') {
            return WarehouseEntry::TYPE_FULL;
        } elseif ($type == '散卡') {
            return WarehouseEntry::TYPE_PARTLY;
        } elseif ($type == '快递') {
            return WarehouseEntry::TYPE_EXPRESS;
        } else {
            return null;
        }
    }

    public function getIsOfficial($isOfficial)
    {
        return (trim($isOfficial) == '是') ? true : false;
    }

    public function onRow(Row $row)
    {
        ++$this->rowsCount;

        $rowIndex = $row->getIndex();
        $row = $row->toArray(null, false, true, $this->endColumn());

        \App\Helper::WriteLog('zipto_reader', json_encode(["class" => static::class, "index" => $rowIndex, "row" => $row]));

        if (!empty($row['trackingNumber'])) {
            $row['trackingNumber'] = Helper::removeBlank($row['trackingNumber']);
            if (!isset($row['warehouse_id'])) {
                throw new LogicException("Line: $rowIndex 仓库编号必填，如IL1");
            }

            $isOfficial = $this->getIsOfficial($row['is_official_shipper']);
            $entryType = $this->getEntryType($row['entry_type']);

            if (!WarehouseEntry::supportEntryType($isOfficial, $entryType)) {
                throw new LogicException('不支持扣费的头程类型2');
            }

            $row['user_id'] = \Auth::user()->id;
            $row['is_official_shipper'] = $isOfficial;
            $row['entry_type'] = $entryType;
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

        // 每次更新入库单商品的总数量
        $this->warehouseEntry->item_count += $row['count'];
        $this->warehouseEntry->save();
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }
}
