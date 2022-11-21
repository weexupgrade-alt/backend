<?php

namespace App\Services\ExcelReader;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\Exceptions\LogicException;
use App\Warehouse;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

class BulkOutboundOrderTransferReader implements ToCollection,WithHeadingRow
{
    private $delivery = null;
    private $rowsCount = 0;

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '仓库代码' => 'warehouse_id',
                '产品条码' => 'barCode',
                '数量' => 'count',
                '产品新条码' => 'newBarCode',
            ];

            return $map[$value] ?? null;
        });
    }

    public function collection(Collection $rows)
    {
        DB::beginTransaction();
        $modelName = $this->newOrder();
        $order = new $modelName();
        $order->warehouse_id = BulkCommodity::currentWarehouse();
        $order->user_id = \Auth::user()->id;
        $order->type = BulkOutboundOrder::TYPE_TRANSFER;
        $order->save();

        $this->delivery = new BulkOutboundOrderDelivery();
        $order->deliveries()->save($this->delivery);

        foreach ($rows as $key => $row)
        {
            ++$this->rowsCount;

            $rowIndex = $key + 2;
            $row = $row->toArray();

            if ($key == 0) {
                $warehouse = Warehouse::byCode($row['warehouse_id']);
                if (!$warehouse) throw new LogicException("Line: $rowIndex 代码为「" . $row['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");
                $order->warehouse_id = $warehouse->id;
                $order = $this->delivery->order;
                $order->save();
            }

            $commodity = $this->commodityQuery()
                ->withoutDisabled()
                ->where('barCode', $row['barCode'])
                ->where('user_id', \Auth::user()->id)
                ->first();

            if (!$commodity) {
                DB::rollBack();
                throw new LogicException("Line: $rowIndex 条码为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传");
            }

            $itemCount = intval($row['count']);
            if ($itemCount < 1) {
                DB::rollBack();
                throw new LogicException("Line: $rowIndex 条码为「" . $row['barCode'] . "」的数量无效, 请检查后重新上传");
            }

            $deliveryItem = new BulkOutboundOrderDeliveryItem([
                'commodity_id' => $commodity->id,
                'count' => $row['count'],
                'new_barcode' => isset($row['newBarCode']) ? $row['newBarCode'] : null,
            ]);
            $this->delivery->items()->save($deliveryItem);
        }
        DB::commit();
    }

    public function newOrder()
    {
        return BulkOutboundOrder::class;
    }

    public function commodityQuery()
    {
        return BulkCommodity::query();
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }
}
