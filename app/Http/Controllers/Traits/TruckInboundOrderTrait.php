<?php

namespace App\Http\Controllers\Traits;

use Carbon\Carbon;
use App\Warehouse;
use App\OrderAddress;
use Illuminate\Http\Request;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\Exceptions\LogicException;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use App\Services\ExcelReader\TruckInboundOrderReader;

trait TruckInboundOrderTrait
{
    protected $is_user = false;
    protected $user_id = null;
    protected function getOrder($id)
    {
        $order = TruckInboundOrder::find($id);
        if (empty($order)) {
            throw new LogicException("Order not found");
        }
        if ($this->is_user && $order->user_id != $this->user_id) {
            throw new LogicException("You don't have permission to access this order");
        }
        return $order;
    }
    protected function buildQuery($query, Request $request)
    {
        $valid = $request->validate([
            'user_id' => 'numeric|gte:80000',
            'state' => 'string|in:draft,submitted,processing,finished',
            'inbound_type' => 'string|in:express,partly,full',
            'inbound_sn' => 'alpha_num|max:16',
            'container_number' => 'alpha_num|max:11',
            'warehouse_id' => 'numeric|gt:0',
            'shipping_mark' => 'alpha_num|max:30',
        ]);
        // 关联的 CLIENT_ID
        if (isset($this->user_id) || isset($valid['user_id'])) {
            $user_id =  isset($this->user_id) ? $this->user_id : $valid['user_id'] ;
            $query->where('user_id', $user_id);
        }
        // 状态
        if (isset($valid['state'])) {
            $query->where('state', $valid['state']);
        }
        // 来货方式
        if (isset($valid['inbound_type'])) {
            $query->where('inbound_type', $valid['inbound_type']);
        }
        // 入单号
        if (isset($valid['inbound_sn'])) {
            $query->where('inbound_sn', 'like', "%{$valid['inbound_sn']}%");
        }
        // 柜号
        if (isset($valid['container_number'])) {
            $query->where('container_number', 'like', "%{$valid['container_number']}%");
        }
        // 仓库ID
        if (isset($valid['warehouse_id'])) {
            $query->where('warehouse_id', $valid['warehouse_id']);
        }
        // 外箱唛
        if (isset($valid['shipping_mark'])) {
            $query->whereHas('outboundOrders', function ($sub) use ($valid) {
                $sub->where('shipping_mark', 'like', "%{$valid['shipping_mark']}%");
            });
        }
        $query->with('outboundOrders');
        return $query->orderBy('created_at', 'DESC');
    }
    protected function createOrder(Request $request)
    {
        if (!$this->user_id) {
            throw new LogicException("User not found");
        }
        $validatedData = array_except($request->validate(TruckInboundOrder::$rules), ['plan_shipping_time','actual_shipping_time']);
        $validatedData['user_id'] = $this->user_id;
        $outboundOrders = $validatedData['outbound_orders'] ?? [];
        $order = null;
        DB::transaction(function () use ($validatedData, $outboundOrders, &$order) {
            $order = TruckInboundOrder::create($validatedData);
            foreach ($outboundOrders as $outboundOrder) {
                $outboundOrder['inbound_id'] = $order->id;
                $outboundOrder['user_id'] = $order->user_id;
                $outboundOrder['container_number'] = $order->container_number;
                $outboundOrder['warehouse_id'] = $order->warehouse_id;
                $vali = validator($outboundOrder, TruckOutboundOrder::$rules);
                if ($vali->fails()) {
                    throw new LogicException($vali->errors()->first());
                }
                $created = TruckOutboundOrder::create($outboundOrder);
                if (empty($outboundOrder['zipto_ref'])) {
                    $created->storeAddress($outboundOrder);
                }
            }
        });
        return $order;
    }
    protected function editOrder(TruckInboundOrder $order, Request $request)
    {
        foreach ($order->getFillable() as $key) {
            if ($request->has($key)) {
                $tmp = $request->input($key);
                if (ends_with($key, '_time')) {
                    $tmp = Carbon::parse($request->input($key));
                }
                $order->setAttribute($key, $tmp);
            }
        }
        $vali = validator($order->toArray(), TruckInboundOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException($vali->errors()->first());
        }
        if ($order->isDirty()) {
            if (($order->isDirty('container_number') || $order->isDirty('warehouse_id')) &&
                $order->currentState() !== TruckInboundOrder::STATE_DRAFT
            ) {
                throw new LogicException("已提交的入单不能编辑");
            }
            DB::transaction(function () use ($order) {
                if ($order->isDirty('container_number')) {
                    TruckOutboundOrder::where('inbound_id', $order->id)->update(['container_number' => $order->container_number]);
                }
                if ($order->isDirty('warehouse_id')) {
                    $warehouse = Warehouse::find($order->warehouse_id);
                    if (!$warehouse || $warehouse->has_truck_service === false) {
                        throw new LogicException("Selected warehouse is not available");
                    }
                    TruckOutboundOrder::where('inbound_id', $order->id)->update(['warehouse_id', $order->warehouse_id]);
                }
                $order->save();
            });
        }
        if ($request->has('event')) {
            $event = $request->validate(['event' => 'string|in:submit,finish'])['event'];
            $order->runEvent($event);
        }
    }
    protected function deleteOrder(TruckInboundOrder $order)
    {
        if ($this->is_user && $order->currentState() != TruckInboundOrder::STATE_DRAFT) {
            throw new LogicException("You can't delete this order");
        }
        if ($order->currentState() == TruckInboundOrder::STATE_UNCHARGED ||
         $order->currentState() == TruckInboundOrder::STATE_FINISHED) {
            throw new LogicException("You can't delete this order");
        }
        DB::transaction(function () use ($order) {
            foreach ($order->outboundOrders as $outbound) {
                if ($outbound->address) {
                    // TruckOutboundOrder address 属性中限制了不返回 id (前端需求)，故不能以传统方式删除
                    OrderAddress::where('orderable_id', $outbound->id)->where('orderable_type', TruckOutboundOrder::class)->delete();
                }
                $outbound->delete();
            }
            $order->delete();
        });
    }

    protected function importFromExcel(Request $request)
    {
        if (!$this->user_id) {
            throw new LogicException("User not found");
        }
        $count = 0;
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $data = new TruckInboundOrderReader();
            Excel::import($data, $file);
            DB::transaction(function () use ($data, &$count) {
                $warehouse = Warehouse::where('code', $data->getZiptoWarehouse())->where('has_truck_service', true)->first();
                if (!$warehouse) {
                    throw new LogicException('未找到填写的仓库,或该仓库没有卡车业务');
                }
                $order = TruckInboundOrder::create([
                    'inbound_type' => 'full',
                    'container_number' => $data->getContainerNumber(),
                    'warehouse_id' => $warehouse->id,
                    'user_id' => $this->user_id,
                ]);
                foreach ($data->getSheetData() as $outboundOrder) {
                    $count ++;
                    $outboundOrder['inbound_id'] = $order->id;
                    $outboundOrder['user_id'] = $order->user_id;
                    $outboundOrder['container_number'] = $order->container_number;
                    $outboundOrder['warehouse_id'] = $order->warehouse_id;
                    $created = TruckOutboundOrder::create($outboundOrder);
                    if (empty($outboundOrder['zipto_ref'])) {
                        $created->storeAddress($outboundOrder);
                    }
                }
            });
        }
        return $count;
    }
}
