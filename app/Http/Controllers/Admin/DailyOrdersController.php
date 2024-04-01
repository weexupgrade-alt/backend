<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\Http\Requests\Admin\DailyOrdersController\IndexRequest;
use App\OutboundOrder;
use App\StateMachineLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Commodity;
use DB;

class DailyOrdersController extends BaseController
{
    public function index(IndexRequest $request)
    {

        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $ordersQuery = OutboundOrder::query()
            ->with([
                'items.commodity' => function ($q) use ($warehouseId) {
                    $q->select(
                        'warehouses_storage_commodities.container_id as container_id',
                        'warehouses_storage_commodities.count as count',
                        'commodities.*',
                    )->leftJoin('warehouses_storage_commodities', function ($join) use ($warehouseId) {
                        $join->on('warehouses_storage_commodities.commodity_id', '=', 'commodities.id')
                            ->where('warehouses_storage_commodities.warehouse_id', $warehouseId);
                    });
                }
            ])
            ->where('state', OutboundOrder::STATE_SORTED)
            ->where('is_imported', false)
            ->whereHas('stateLogs', function ($query) {
                $now = Carbon::now();
                $query->where('to', OutboundOrder::STATE_SORTED)
                    ->where('created_at', '>', $now->subDay(3));
            })->orderBy('orderId', 'asc');

        $orders = $ordersQuery->get();
        $orders = $orders->filter(function ($order, $key) {
            $date = Carbon::now()->subDay(1)->toDateString();
            return $order->order_type != OutboundOrder::TYPE_OUTBOUND_ORDER || (count($order->stateLogs->where('to', OutboundOrder::STATE_SORTED)->where('created_at', '<', $date)) != 1);
        })->values();

        return $this->response($orders);
    }
}
