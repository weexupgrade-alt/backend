<?php

namespace App\Http\Controllers\Traits;

use App\Models\TruckQueryOrder;
use App\Exceptions\LogicException;
use Illuminate\Http\Request;
use Carbon\Carbon;

trait TruckQueryOrderTrait
{
    protected $userId;
    protected $is_user = false;
    protected function buildQuery($query, $request)
    {
        $request->validate([
            'status' => 'string|in:draft,quering,auto_responsed,answered,used,outdated',
            'querySN' => 'alpha_num|max:16',
            'query_sn' => 'alpha_num|max:16',
            'liveOrDrop' => 'string|in:live,drop',
            'live_or_drop' => 'string|in:live,drop',
            'predictedDeliveryStart' => 'date',
            'predicted_delivery_start' => 'date',
            'predictedDeliveryEnd' => 'date',
            'predicted_delivery_end' => 'date',
        ]);
        TruckQueryOrder::checkOutdated();
        // 查询单状态
        $status = $request->input('status');
        if ($status) {
            if ($status == TruckQueryOrder::STATE_ANSWERED) {
                $query->where(function ($subq) {
                    return $subq->where('status', TruckQueryOrder::STATE_ANSWERED)
                        ->orWhere('status', TruckQueryOrder::STATE_AUTO_RESPONSED);
                });
            } else {
                $query->where('status', $status);
            }
        }
        // 查询单号
        $query_sn = $request->input('querySN') ?? $request->input('query_sn');
        if ($query_sn) {
            $query->where('querySN', 'like', '%'.$query_sn.'%');
        }

        $live_or_drop = $request->input('liveOrDrop') ?? $request->input('live_or_drop');
        if ($live_or_drop) {
            $query->where('liveOrDrop', $live_or_drop);
        }

        // 预计送达开始时间
        $predicted_start = $request->input('predictedDeliveryStart') ?? $request->input('predicted_delivery_start');
        if ($predicted_start) {
            $query->where('predictedDeliveryStart', '>=', $predicted_start);
        }

        // 预计送达结束时间
        $predicted_end = $request->input('predictedDeliveryEnd') ?? $request->input('predicted_delivery_end');
        if ($predicted_end) {
            $query->where('predictedDeliveryEnd', '>=', $predicted_end);
        }

        return $query->orderBy('created_at', 'desc')->orderBy('status');
    }

    protected function getOrder($id)
    {
        $order = TruckQueryOrder::find($id);
        if (empty($order)) {
            throw new LogicException("Order not found");
        }
        if ($this->is_user && $order->userId != $this->userId) {
            throw new LogicException("You don't have permission to access this order");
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
