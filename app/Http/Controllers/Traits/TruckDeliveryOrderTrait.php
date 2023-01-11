<?php

namespace App\Http\Controllers\Traits;

use App\Models\TruckDeliveryOrder;
use App\Models\TruckQueryOrder;
use App\Exceptions\LogicException;
use Carbon\Carbon;
use Illuminate\Http\Request;

trait TruckDeliveryOrderTrait
{
    protected function buildQuery($query, Request $request)
    {
        if ($request->input('state')) {
            // 送货单状态
            $query->where('state', $request->input('state'));
        }
        if ($request->input('userId')) {
            // 关联的 CLIENT_ID
            $query->where('userId', $request->input('userId'));
        }
        if ($request->input('deliverySN')) {
            // 送货单号
            $query->where('deliverySN', 'like', '%'.$request->input('deliverySN').'%');
        }
        if ($request->input('containerNumber')) {
            // 柜号
            $query->where('containerNumber', 'like', '%'.$request->input('containerNumber').'%');
        }
        if ($request->input('arrivedAtRange')) {
            // 到港时间
            list($startDate, $endDate) = explode(' - ', $request->input('arrivedAtRange'));
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $query->whereBetween('arrivedAt', [$from, $to]);
        }
        $query->with('queryOrder:id,querySN');

        return $query;
    }
    protected function getOrder($id)
    {
        $order = TruckDeliveryOrder::find($id);
        if (empty($order)) {
            throw new LogicException("Order not found");
        }
        return $order;
    }
    protected function editOrder(TruckDeliveryOrder $order, Request $request)
    {
        foreach ($order->getFillable() as $key) {
            if ($request->input($key)) {
                $tmp = $request->input($key);
                if ($key == 'arrivedAt' || $key == 'shipUnloadAt' || $key == 'freeChargeUntil') {
                    $tmp = Carbon::parse($request->input($key));
                }
                if ($key == 'email') {
                    $emailVali = validator(['emails' =>explode(',', $request->input('email'))], ['emails.*'=>'required|email']);
                    if ($emailVali->fails()) {
                        throw new LogicException('Invalid email address');
                    }
                }
                $order->editable($key)->setAttribute($key, $tmp);
            }
        }
        if ($request->input('dourl')) {
            $order->saveDourl($request->input('dourl'));
        }
        $vali = validator($order->toArray(), TruckDeliveryOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException($vali->errors()->first());
        }
        if ($order->isOverWeight() && empty($order->extra_files)) {
            throw new LogicException('Overweight extra files required');
        }
        if ($request->input('event')) {
            $order->runEvent($request->input('event'));
        }
        $order->checkDetails()->save();
    }
    protected function createOrder(Request $request)
    {
        $validatedData = $request->validate(TruckDeliveryOrder::$rules);
        $query = TruckQueryOrder::find($validatedData['queryId']);
        if (empty($query)) {
            throw new LogicException("Query order not found");
        }
        if (!$query->isAnswered()) {
            throw new LogicException("Query order must be answered");
        }
        $query->valid();

        $emailVali = validator(['emails' =>explode(',', $validatedData['email'])], ['emails.*'=>'required|email']);
        if ($emailVali->fails()) {
            throw new LogicException('Invalid email address');
        }
        $order = new TruckDeliveryOrder($validatedData);
        if (isset($validatedData['arrivedAt'])) {
            $order->arrivedAt = Carbon::parse($validatedData['arrivedAt']);
        }
        if (isset($validatedData['shipUnloadAt'])) {
            $order->shipUnloadAt = Carbon::parse($validatedData['shipUnloadAt']);
        }
        if (isset($validatedData['dourl'])) {
            $order->saveDourl($validatedData['dourl']);
        }
        $order->chargeTable = $query->charge_items;
        $order->userId = $query->userId;
        $order->deliverySN = TruckDeliveryOrder::generateSN($query->userId);
        $order->checkDetails()->save();
        $query->checkUse();
        return $order;
    }
}
