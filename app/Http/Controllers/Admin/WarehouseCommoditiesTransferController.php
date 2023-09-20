<?php

namespace App\Http\Controllers\Admin;

use App\Models\WarehouseCommoditiesTransfer;
use App\Models\WarehouseStorageTask;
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
        // 先查看有无已有任务：
        $task = WarehouseStorageTask::where([
            'source_id' => $order_id,
            'commodity_id' => $commodity->id,
        ])->first();
        if (!$task){
            // 生成补货方案
            $task = WarehouseCommoditiesTransfer::generate($order, $orderItem);
        }
        $task['backlogs'] = $task->backLogs();
        return $this->response($task);
    }

    public function finish($id)
    {
        // 原子锁防止并发提交
        Cache::lock("oubound_transfer" . $id, 50)->get(function () use ($id) {
            $task = WarehouseStorageTask::find($id);
            $task->finish();
        });
        return $this->response([], "补货成功");
    }

}
