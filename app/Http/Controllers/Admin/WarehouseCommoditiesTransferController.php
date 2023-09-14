<?php

namespace App\Http\Controllers\Admin;

use App\Models\WarehouseCommoditiesTransfer;
use App\OrderItem;
use App\OutboundOrder;
use Illuminate\Support\Facades\Cache;

class WarehouseCommoditiesTransferController extends BaseController
{
    /**
     * 生成补货方案
     */
    public function create(){
        $this->validate(request(), [
            'order_id' => 'required',
            'item_id' => 'required',
        ]);
        $order_id = request('order_id');
        $item_id = request('item_id');
        $order = OutboundOrder::find($order_id);
        $orderItem = OrderItem::find($item_id);
        $commodity = $orderItem->commodity;
        // 先查看有无已有补货方案：
        $warehouseCommoditiesTransfer = WarehouseCommoditiesTransfer::where('source_id', $order_id)
            ->where('source', WarehouseCommoditiesTransfer::SOURCE_OUTBOUND)
            ->where('warehouse_id', $order->warehouse_id)
            ->where('commodity_id', $commodity->id)->first();
        if (!$warehouseCommoditiesTransfer){
            // 生成补货方案
            $warehouseCommoditiesTransfer = WarehouseCommoditiesTransfer::generate($order, $orderItem);
        }
        $warehouseCommoditiesTransfer['logs'] = $warehouseCommoditiesTransfer->logs();
        return $this->response($warehouseCommoditiesTransfer);
    }

    public function finish($id)
    {
        // 原子锁防止并发提交
        Cache::lock("oubound_transfer" . $id, 50)->get(function () use ($id) {
            $transfer = WarehouseCommoditiesTransfer::find($id);
            $transfer->finish();
        });
        return $this->response([], "补货成功");
    }

}
