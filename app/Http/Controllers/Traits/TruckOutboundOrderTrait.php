<?php

namespace App\Http\Controllers\Traits;

use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\Exceptions\LogicException;

trait TruckOutboundOrderTrait
{
    protected function getOrder($id)
    {
        $order = TruckOutboundOrder::find($id);
        if (empty($order)) {
            throw new LogicException("Order not found");
        }
        return $order;
    }
    protected function buildQuery($query, Request $request)
    {
        $valid = $request->validate([
            'user_id' => 'numeric|gt:80000',
            'state' => 'string|in:draft,waiting,sorted,request_pause,paused,waiting_for_ship,finished,uncharged',
            'inbound_sn' => 'alpha_num',
            'container_number' => 'alpha_num',
            'outbound_type' => 'string|in:express,partly,full',
            'outbound_dest' => 'string|in:amazon,zipto,private',
            'shipping_channel_key' => 'alpha_dash',
            'shipping_mark' => 'alpha_num',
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
        // 入单号
        if (isset($valid['inbound_sn'])) {
            $query->where('inbound_sn', 'like', "%{$valid['inbound_sn']}%");
        }
        // 柜号
        if (isset($valid['container_number'])) {
            $query->where('container_number', 'like', "%{$valid['container_number']}%");
        }
        // 配送类型
        if (isset($valid['outbound_type'])) {
            $query->where('outbound_type', $valid['outbound_type']);
        }
        // 配送地址
        if (isset($valid['outbound_dest'])) {
            $query->where('outbound_dest', $valid['outbound_dest']);
        }
        // 配送渠道
        if (isset($valid['shipping_channel_key'])) {
            $query->where('shipping_channel_key', $valid['shipping_channel_key']);
        }
        // 外箱唛
        if (isset($valid['shipping_mark'])) {
            $query->where('shipping_mark', 'like', "%{$valid['shipping_mark']}%");
        }
        // 按仓库筛选
        if (isset($valid['warehouse_id'])) {
            $query->whereHas('inboundOrder', function ($sub) use ($valid) {
                $sub->where('warehouse_id', $valid['warehouse_id']);
            });
        }
        return $query->orderBy('created_at', 'DESC');
    }
    protected function createOrder(Request $request)
    {
        if (!$this->user_id) {
            throw new LogicException("User not found");
        }
        $inbound_id = $request->input('inbound_id');
        $order = TruckInboundOrder::find($inbound_id);
        if (!$order) {
            throw new LogicException("Inbound order not found");
        }
        $data = $request->all();
        $data['user_id'] = $this->user_id;
        $data['inbound_id'] = $order->id;
        $data['container_number'] = $order->container_number;

        $vali = validator($data, TruckOutboundOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException($vali->errors()->first());
        }
        $order = TruckOutboundOrder::create($data);
        if (!empty($data['street1']) && !empty($data['postal_code'])) {
            $order->storeAddress($data);
        }
        return $order;
    }
    protected function editOrder(TruckOutboundOrder $order, Request $request, Bool $is_admin = false)
    {
        foreach ($order->getFillable() as $key) {
            if ($request->input($key)) {
                $tmp = $request->input($key);
                if ($key == 'plan_fba_time' || $key == 'actual_fba_time' || $key == 'pallet_time' || $key == 'shipping_time' || $key == 'ready_time'|| $key == 'pickup_time') {
                    $tmp = Carbon::parse($request->input($key));
                }
                $order->setAttribute($key, $tmp);
            }
        }
        $vali = validator($order->toArray(), TruckOutboundOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException($vali->errors()->first());
        }
        $order->save();
        if ($order->address) {
            $address = $order->address;
            foreach ($address->getFillable() as $key) {
                if ($request->input($key)) {
                    $address->setAttribute($key, $request->input($key));
                }
            }
            $address->save();
        }
        if ($request->input('event')) {
            $event = $request->input('event');
            $forbidden = ['sort','confirm_pause','ready','uncharge','finish'];
            if (!$is_admin && in_array($forbidden, $event)) {
                throw new LogicException("You can't run this order event");
            }
            $order->runEvent($event);
        }
    }
}
