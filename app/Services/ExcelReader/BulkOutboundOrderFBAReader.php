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
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

class BulkOutboundOrderFBAReader implements ToCollection,WithHeadingRow
{
    private $delivery = null;
    private $box = null;
    private $rowsCount = 0;

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '仓库编码' => 'warehouse_id',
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
        $order->type = BulkOutboundOrder::TYPE_FBA;
        $order->save();

        $this->delivery = new BulkOutboundOrderDelivery();
        $order->deliveries()->save($this->delivery);

        foreach ($rows as $row)
        {
            ++$this->rowsCount;

            $rowIndex = $row->getIndex();
            $row = $row->toArray();

            if ($rowIndex == 0) {
                $order = $this->delivery->order;
                $order->warehouse_id = $row['warehouse_id'];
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
                'new_barcode' => isset($row['newBarcode']) ? $row['newBarcode'] : null,
            ]);
            $this->delivery->items()->save($deliveryItem);

            $boxItem = new BulkOutboundOrderDeliveryBoxItem();
            $boxItem->commodity_id = $commodity->id;
            $boxItem->count = $row['count'];
            $this->box->items()->save($boxItem);
        }
        DB::commit();
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }
}
