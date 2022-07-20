<?php

namespace App\Services\ExcelReader;

use App\Warehouse;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\Exceptions\LogicException;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class BulkOutboundOrderWayfairReader extends DefaultValueBinder implements OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $delivery = null;
    private $box = null;
    private $rowsCount = 0;

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '运单号' => 'tracking_no',
                '产品条码' => 'barCode',
                '数量' => 'count',
                '仓库代码' => 'warehouse_id',
            ];
            return $map[$value] ?? null;
        });

        $modelName = $this->newOrder();
        $order = new $modelName();
        $order->warehouse_id = BulkCommodity::currentWarehouse();
        $order->user_id = \Auth::user()->id;
        $order->type = BulkOutboundOrder::TYPE_WAYFAIR;
        $order->save();

        $this->delivery = new BulkOutboundOrderDelivery();
        $order->deliveries()->save($this->delivery);
    }

    public function newOrder()
    {
        return BulkOutboundOrder::class;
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
        $row = $row->toArray();

        \App\Helper::WriteLog('zipto_reader', json_encode(["class" => static::class, "index" => $rowIndex, "row" => $row]));

        if ($rowIndex == 0) {
            $order = $this->delivery->order;
            $order->warehouse_id = $row['warehouse_id'];
            $order->save();
        }

        if (!empty($row['tracking_no'])) {
            if ($this->delivery->boxes->count() > 0) {
                throw new LogicException("Line: $rowIndex 」一个订单只能上传一个箱子。");
            }
            $this->box = new BulkOutboundOrderDeliveryBox();
            $this->box->type = 'box';
            $this->box->tracking_no = $row['tracking_no'];
            $this->delivery->boxes()->save($this->box);
        }

        $commodity = $this->commodityQuery()
            ->withoutDisabled()
            ->where('barCode', $row['barCode'])
            ->where('user_id', \Auth::user()->id)
            ->first();

        if (!$commodity) {
            throw new LogicException("Line: $rowIndex 条码为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传");
        }

        $itemCount = intval($row['count']);
        if ($itemCount < 1) {
            throw new LogicException("Line: $rowIndex 条码为「" . $row['barCode'] . "」的数量无效, 请检查后重新上传");
        }

        $deliveryItem = new BulkOutboundOrderDeliveryItem([
            'commodity_id' => $commodity->id,
            'count' => $row['count']
        ]);
        $this->delivery->items()->save($deliveryItem);

        $boxItem = new BulkOutboundOrderDeliveryBoxItem();
        $boxItem->commodity_id = $commodity->id;
        $boxItem->count = $row['count'];
        $this->box->items()->save($boxItem);
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }
}
