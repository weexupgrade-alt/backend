<?php

namespace App\Http\Controllers\Traits;

use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Models\TruckOutboundOrder;
use App\Exceptions\LogicException;
use App\Models\TruckInboundOrder;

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
        // 关联的 CLIENT_ID
        $user_id = isset($this->user_id) ? $this->user_id : $request->input('user_id');
        if ($user_id) {
            $query->where('user_id', $user_id);
        }
        // 状态
        $state = $request->input('state');
        if ($state) {
            $query->where('state', $state);
        }
        // 入单号
        $inbound_sn = $request->input('inbound_sn');
        if ($inbound_sn) {
            $query->where('inbound_sn', 'like', "%{$inbound_sn}%");
        }
        // 柜号
        $container_number = $request->input('container_number');
        if ($container_number) {
            $query->where('container_number', 'like', "%{$container_number}%");
        }
        // 配送类型
        $outbound_type = $request->input('outbound_type');
        if ($outbound_type) {
            $query->where('outbound_type', $outbound_type);
        }
        // 配送地址
        $outbound_dest = $request->input('outbound_dest');
        if ($outbound_dest) {
            $query->where('outbound_dest', $outbound_dest);
        }
        // 配送渠道
        $shipping_channel_key = $request->input('shipping_channel_key');
        if ($shipping_channel_key) {
            $query->where('shipping_channel_key', $shipping_channel_key);
        }
        // 外箱唛
        $shipping_mark = $request->input('shipping_mark');
        if ($shipping_mark) {
            $query->where('shipping_mark', 'like', "%{$shipping_mark}%");
        }
        // 按仓库筛选
        $warehouse_id = $request->input('warehouse_id');
        if ($warehouse_id) {
            $query->whereHas('inboundOrder', function ($sub) use ($warehouse_id) {
                $sub->where('warehouse_id', $warehouse_id);
            });
        }
        return $query;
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
