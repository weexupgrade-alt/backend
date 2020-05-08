<?php

namespace App\Http\Controllers\Admin;

use App\BatchOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Commodity;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use DB;
use App\Traits\ImagesToPdf;

class BatchOutboundOrdersController extends BaseController
{
    use ImagesToPdf;

    public function printLabels(Request $request)
    {
        $ids = $request->input('ids');
        $orders = OutboundOrder::whereIn('batch_id', $ids)->get()->sortBy('sortIndex');

        $imageUrls = $orders->map(function ($order) {
            return $order->sort_image_urls;
        })->flatten();

        $file = $this->imagesToPdf($imageUrls);

        return redirect('/labels-dir/' . basename($file));
    }

    public function index(Request $request)
    {
        $queryState = $request->input('queryState', BatchOutboundOrder::STATE_SORTING);
        $batchQuery = BatchOutboundOrder::with('orders.items.commodity')
            ->whereHas('orders', function ($query) {
                return $query->where('outbound_orders.warehouse_id', Commodity::currentWarehouse());
            })
            ->orderBy('id', 'desc');

        if ($queryState) {
            $batchQuery = $batchQuery->where('state', $queryState);
        }

        $batch_orders = $batchQuery->paginate(100);

        return view('admin.batch-outbound-orders.index', compact('queryState', 'batch_orders', 'warehouseId'));
    }

    public function create(Request $request)
    {
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryIsMultiOrder = $request->input('queryIsMultiOrder');
        $queryHasPackage = $request->input('queryHasPackage');
        $queryShippingChannel = $request->input('queryShippingChannel');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $pageCount = $request->input('pageCount', 100);

        $baseQuery = OutboundOrder::select(
            'outbound_orders.orderId',
            'outbound_orders.id',
            'outbound_orders.user_id',
            'outbound_orders.shipping_channel_key',
            DB::raw('bool_and((order_items.count <= (COALESCE(warehouse_storage_stacks.count, 0) + COALESCE(warehouse_storage_rakes.count, 0) - COALESCE(commodity_warehouses.sorting_count, 0) ))) as sufficiency')
        )
            ->where('outbound_orders.warehouse_id', $warehouseId)
            ->leftJoin('order_items', function ($join) {
                $join->on('order_items.orderable_id', '=', 'outbound_orders.id')
                    ->where('orderable_type', '=', "App\OutboundOrder");
            })
            ->leftJoin('commodity_warehouses', function ($join) use ($warehouseId) {
                $join->on('commodity_warehouses.commodity_id', '=', 'order_items.commodity_id')
                    ->where('commodity_warehouses.warehouse_id', $warehouseId);
            })
            ->leftJoin('warehouse_storage_rakes', function ($join) use ($warehouseId) {
                $join->on('warehouse_storage_rakes.commodity_id', '=', 'order_items.commodity_id')
                    ->where('warehouse_storage_rakes.warehouse_id', $warehouseId);
            })
            ->leftJoin('warehouse_storage_stacks', function ($join) use ($warehouseId) {
                $join->on('warehouse_storage_stacks.commodity_id', '=', 'order_items.commodity_id')
                    ->where('warehouse_storage_stacks.warehouse_id', $warehouseId);
            })
            ->where('outbound_orders.state', OutboundOrder::STATE_WAITING_FOR_SORT)
            ->groupBy(['outbound_orders.id'])
            ->orderBy('sufficiency', 'desc');

        if ($queryOrderId) {
            $baseQuery->where('outbound_orders.orderId', 'like', '%' . $queryOrderId . '%');
        }

        if ($queryUserId) {
            $baseQuery->where('outbound_orders.user_id', $queryUserId);
        }

        if ($queryShippingChannel) {
            $baseQuery->where('outbound_orders.shipping_channel_key', $queryShippingChannel);
        }

        if ($queryHasPackage == 'true') {
            $baseQuery->where('outbound_orders.package_id', '!=', 0);
        } else if ($queryHasPackage == 'false') {
            $baseQuery->where('outbound_orders.package_id', '=', 0);
        }

        if ($queryIsMultiOrder == 'true') {
            $baseQuery->has('items', '>', 1);
        } else if ($queryIsMultiOrder == 'false') {
            $baseQuery->has('items', '=', 1);
        }

        $confirmedOrders = $baseQuery->paginate($pageCount);

        return view('admin.batch-outbound-orders.create', compact(
            'confirmedOrders',
            'queryOrderId',
            'queryUserId',
            'queryIsMultiOrder',
            'queryHasPackage',
            'queryShippingChannel',
            'warehouseId'
        ));
    }

    public function show($id)
    {
        $batch_order = BatchOutboundOrder::with('orders.items.commodity')->find($id);
        $html = view('admin.batch-outbound-orders.show', compact('batch_order'))->render();
        return response()->json($html);
    }

    public function finish($id)
    {
        $batchOrder = BatchOutboundOrder::find($id);
        $batchOrder->runEvent('finish_sort');

        request()->session()->flash('message', '操作成功');
        return back();
    }

    public function cancel($id)
    {
        $batchOrder = BatchOutboundOrder::find($id);

        DB::transaction(function () use ($batchOrder) {
            $batchOrder->orders->each(function ($order) {
                $order->runEvent('cancel_sort');
            });

            $batchOrder->delete();
        });

        request()->session()->flash('message', '操作成功');
        return back();
    }

    public function store(Request $request)
    {
        $ids = $request->input('ids', []);

        if (empty($ids)) {
            throw new LogicException('批次订单为空 无法创建');
        }

        DB::transaction(function () use ($ids) {
            $batch = new BatchOutboundOrder();
            $batch->save();

            $orders = OutboundOrder::whereIn('id', $ids)->get();
            $batch->orders()->saveMany($orders);

            foreach ($orders as $order) {
                if ($order->stockOut()) {
                    throw new LogicException('订单' . $order->orderId . '库存不足');
                }
                $order->runEvent('sort');
            }

            $orderShippingChannelKeys = $orders->map(function ($order) {
                return $order->shipping_channel_key;
            });

            // 自定义渠道 不能和非自定义渠道订单一起分拣
            if ($orderShippingChannelKeys->count() > 1 && $orderShippingChannelKeys->contains('PAC_SS')) {
                throw new LogicException('自定义渠道不能和非自定义渠道订单一起分拣');
            }
        });

        return response()->json('创建成功');
    }
}
