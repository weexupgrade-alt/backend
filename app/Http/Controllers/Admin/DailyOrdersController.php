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

        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $ordersQuery = OutboundOrder::query()
            ->with([
                'items.commodity' => function ($q) use ($warehouseId) {
                    $q->select(
                        'v2_warehouses_storage_box_commodities.container_id as container_id',
                        'v2_warehouses_storage_box_commodities.count as count',
                        'unique_commodities.*',
                    )->leftJoin('v2_warehouses_storage_box_commodities', function ($join) use ($warehouseId) {
                        $join->on('v2_warehouses_storage_box_commodities.commodity_id', '=', 'unique_commodities.id')
                            ->where('v2_warehouses_storage_box_commodities.warehouse_id', $warehouseId);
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
