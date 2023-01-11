<?php

namespace App\Http\Controllers\Traits;

use App\Models\TruckQueryOrder;
use App\Exceptions\LogicException;
use Illuminate\Http\Request;
use Carbon\Carbon;

trait TruckQueryOrderTrait
{
    protected function buildQuery($query, $request)
    {
        if ($request->input('status')) {
            // 查询单状态
            if ($request->input('status') == TruckQueryOrder::STATE_ANSWERED) {
                $query->where(function ($subq) {
                    return $subq->where('status', TruckQueryOrder::STATE_ANSWERED)
                        ->orWhere('status', TruckQueryOrder::STATE_AUTO_RESPONSED);
                });
            } else {
                $query->where('status', $request->input('status'));
            }
        }
        if ($request->input('querySN')) {
            // 查询单号
            $query->where('querySN', 'like', '%'.$request->input('querySN').'%');
        }

        if ($request->input('liveOrDrop')) {
            $query->where('liveOrDrop', $request->input('liveOrDrop'));
        }

        if ($request->input('predictedDeliveryStart')) {
            // 预计送达开始时间
            $query->where('predictedDeliveryStart', '>=', $request->input('predictedDeliveryStart'));
        }

        if ($request->input('predictedDeliveryEnd')) {
            // 预计送达结束时间
            $query->where('predictedDeliveryEnd', '<=', $request->input('predictedDeliveryEnd'));
        }

        return $query;
    }

    protected function getOrder($id)
    {
        $order = TruckQueryOrder::find($id);
        if (empty($order)) {
            throw new LogicException("Order not found");
        }
        $order->append('charge_items');
        return $order;
    }
    protected function editOrder(TruckQueryOrder $order, Request $request)
    {
        if ($order->currentState() != TruckQueryOrder::STATE_DRAFT) {
            throw new LogicException("Can't update order in state ".$order->currentState());
        }
        foreach ($order->getFillable() as $key) {
            if ($request->input($key)) {
                if ($key == 'predictedDeliveryStart' || $key == 'predictedDeliveryEnd') {
                    $order->$key = Carbon::parse($request->input($key));
                } else {
                    $order->$key = $request->input($key);
                }
            }
        }
        $vali = validator($order->toArray(), TruckQueryOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException($vali->errors()->first());
        }
        if ($request->input('event')) {
            $order->runEvent($request->input('event'));
        }
        $order->checkdate()->save();
    }
}
