<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\OutboundOrder;
use App\StateMachineLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Commodity;
use DB;

class DailyOrdersController extends BaseController
{
    public function index(Request $request)
    {
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $ordersQuery = OutboundOrder::query()
            ->with([
                'items.commodity' => function ($q) use ($warehouseId) {
                    $q->select(
                        'warehouse_storage_stacks.container_id as stack_container_id',
                        'warehouse_storage_stacks.count as stack_count',
                        'warehouse_storage_rakes.container_id as rack_container_id',
                        'warehouse_storage_rakes.count as rack_count',
                        'commodities.*',
                    )
                        ->leftJoin('warehouse_storage_stacks', function ($join) use ($warehouseId) {
                            $join->on('warehouse_storage_stacks.commodity_id', '=', 'commodities.id')
                                ->where('warehouse_storage_stacks.warehouse_id', $warehouseId);
                        })->leftJoin('warehouse_storage_rakes', function ($join) use ($warehouseId) {
                            $join->on('warehouse_storage_rakes.commodity_id', '=', 'commodities.id')
                                ->where('warehouse_storage_rakes.warehouse_id', $warehouseId);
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
