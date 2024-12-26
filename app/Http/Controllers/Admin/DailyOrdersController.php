<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Http\Requests\Admin\DailyOrdersController\IndexRequest;
use App\OutboundOrder;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;

class DailyOrdersController extends BaseController
{
    public function index(IndexRequest $request)
    {

        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $warehousesStorageBoxCommoditiesTable = (new WarehouseStorageBoxCommodity())->getTable();

        $ordersQuery = OutboundOrder::query()
            ->with([
                'items.commodity' => function ($q) use ($warehouseId, $warehousesStorageBoxCommoditiesTable) {
                    $q->select(
                        "{$warehousesStorageBoxCommoditiesTable}.container_id as container_id",
                        "{$warehousesStorageBoxCommoditiesTable}.count as count",
                        'commodities.*',
                    )->leftJoin("{$warehousesStorageBoxCommoditiesTable}", function ($join) use ($warehouseId, $warehousesStorageBoxCommoditiesTable) {
                        $join->on("{$warehousesStorageBoxCommoditiesTable}.commodity_id", '=', 'commodities.id')
                            ->where("{$warehousesStorageBoxCommoditiesTable}.warehouse_id", $warehouseId)
                            ->whereNull("{$warehousesStorageBoxCommoditiesTable}.deleted_at");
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
