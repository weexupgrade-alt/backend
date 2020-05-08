<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\OutboundOrder;
use App\StateMachineLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class DailyOrdersController extends BaseController
{
    public function index()
    {
        $orders_query = OutboundOrder::query()
            ->with('items.commodity.rack')
            ->with('items.commodity.stack')
            ->where('state', OutboundOrder::STATE_SORTED)
            ->where('is_imported', false)
            ->whereHas('stateLogs', function ($query) {
                $now = Carbon::now();
                $query->where('to', OutboundOrder::STATE_SORTED)
                    ->where('created_at', '>', $now->subDay(3));
            })->orderBy('orderId', 'asc');

        $orders = $orders_query->get();

        $date = Carbon::now()->subDay(1)->toDateString();

        foreach ($orders as $key => $order) {
            if ($order->order_type == 'outbound_order') {
                $res = $order->stateLogs->where('to', OutboundOrder::STATE_SORTED)->where('created_at', '<', $date);
                if (count($res) == 1) {
                    unset($orders[$key]);
                }
            }
        }

        return view('admin.daily-orders.index', [
            'orders' => $orders,
        ]);
    }
}
