<?php

namespace App\Http\Controllers\Admin;

use App\Models\WarehouseCommoditiesTransfer;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\OutboundOrder;
use Illuminate\Support\Facades\Cache;

class WarehouseStorageTaskController extends BaseController
{
    public function index()
    {
        $query = WarehouseStorageTask::query();
        $query->with(['log', 'warehouse', 'commodity', 'source']);
        $query->orderBy('id', 'desc');
        $query->where('status', WarehouseStorageTask::STATUS_STARTING);
        $query->where('source_type', WarehouseCommoditiesTransfer::class);
        $tasks = $query->paginate();
        return $this->response($tasks);
    }

    /**
     * 生成订单补货方案
     */
    public function createOutboundTransfer(){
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
            $task = WarehouseStorageTask::generate($order, $orderItem);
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


    /**
     * @param $id
     * 取消一个分拣方案
     */
    public function cancel($id){
        $task = WarehouseStorageTask::find($id);
        $task->cancel();
        return $this->response([], "取消成功");
    }
}
