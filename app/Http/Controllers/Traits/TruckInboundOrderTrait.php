<?php

namespace App\Http\Controllers\Traits;

use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\Exceptions\LogicException;
use Illuminate\Support\Facades\DB;

trait TruckInboundOrderTrait
{
    protected function getOrder($id)
    {
        $order = TruckInboundOrder::find($id);
        if (empty($order)) {
            throw new LogicException("Order not found");
        }
        return $order;
    }
    protected function buildQuery($query, Request $request)
    {
        $valid = $request->validate([
            'user_id' => 'numeric|gte:80000',
            'state' => 'string|in:draft,submitted,processing,finished',
            'inbound_type' => 'string|in:express,partly,full',
            'inbound_sn' => 'alpha_num',
            'container_number' => 'alpha_num',
            'shipper_order' => 'alpha_num',
            'warehouse_id' => 'numeric|gt:0',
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
        // SO
        if (isset($valid['shipper_order'])) {
            $query->where('shipper_order', 'like', "%{$valid['shipper_order']}%");
        }
        // 仓库ID
        if (isset($valid['warehouse_id'])) {
            $query->where('warehouse_id', $valid['warehouse_id']);
        }
        return $query->orderBy('created_at', 'DESC');
    }
    protected function createOrder(Request $request)
    {
        if (!$this->user_id) {
            throw new LogicException("User not found");
        }
        $validatedData = $request->validate(TruckInboundOrder::$rules);
        $validatedData['user_id'] = $this->user_id;
        $outboundOrders = $request->input('outbound_orders');
        $order = null;
        DB::transaction(function () use ($validatedData, $outboundOrders, &$order) {
            $order = TruckInboundOrder::create($validatedData);
            foreach ($outboundOrders as $outboundOrder) {
                $outboundOrder['inbound_id'] = $order->id;
                $outboundOrder['user_id'] = $order->user_id;
                $outboundOrder['container_number'] = $order->container_number;
                $vali = validator($outboundOrder, TruckOutboundOrder::$rules);
                if ($vali->fails()) {
                    throw new LogicException($vali->errors()->first());
                }
                $created = TruckOutboundOrder::create($outboundOrder);

                $created->storeAddress($outboundOrder);
            }
        });
        return $order;
    }
    protected function editOrder(TruckInboundOrder $order, Request $request)
    {
        foreach ($order->getFillable() as $key) {
            if ($request->input($key)) {
                $tmp = $request->input($key);
                if ($key == 'plan_shipping_time' || $key == 'actual_shipping_time' || $key == 'finish_time') {
                    $tmp = Carbon::parse($request->input($key));
                }
                $order->setAttribute($key, $tmp);
            }
        }
        $vali = validator($order->toArray(), TruckInboundOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException($vali->errors()->first());
        }
        $order->save();
        if ($request->input('event')) {
            $order->runEvent($request->input('event'));
        }
    }
    protected function deleteOrder(TruckInboundOrder $order, Bool $is_admin = false)
    {
        if (!$is_admin && $order->currentState() != TruckInboundOrder::STATE_DRAFT) {
            throw new LogicException("You can't delete this order");
        }
        if ($order->currentState() == TruckInboundOrder::STATE_UNCHARGED ||
         $order->currentState() == TruckInboundOrder::STATE_FINISHED) {
            throw new LogicException("You can't delete this order");
        }
        DB::transaction(function () use ($order) {
            foreach ($order->outboundOrders as $outbound) {
                if ($outbound->address) {
                    $outbound->address->delete();
                }
                $outbound->delete();
            }
            $order->delete();
        });
    }
}
