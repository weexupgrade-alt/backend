<?php

namespace App\Http\Controllers\Admin;

use App\BatchOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Commodity;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\ZFilesService;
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
        })->flatten()->all();

        if (empty($imageUrls)) {
            throw new LogicException('no labels found.');
        }

        // $fileService = new ZFilesService();
        // $labelLink = $fileService->batchPrintLabels($imageUrls);
        // return redirect($labelLink);

        $file = $this->imagesToPdf($imageUrls);
        return redirect('/labels-dir/' . basename($file));
    }

    public function index(Request $request)
    {
        $warehouseId = Commodity::currentWarehouse();
        $queryState = $request->input('queryState', BatchOutboundOrder::STATE_SORTING);
        $batchQuery = BatchOutboundOrder::select(DB::raw("*,
            (
                select COALESCE(COUNT(DISTINCT(order_items.commodity_id)), 0) from order_items
                left join outbound_orders on order_items.orderable_id = outbound_orders.id
                where order_items.orderable_type = 'App\OutboundOrder'
                and outbound_orders.batch_id = batch_outbound_orders.id
                and outbound_orders.deleted_at IS NULL
                and outbound_orders.warehouse_id = " . $warehouseId . "
            ) as sku_count,
            (
                select COALESCE(SUM(count), 0) from order_items
                left join outbound_orders on order_items.orderable_id = outbound_orders.id
                where order_items.orderable_type = 'App\OutboundOrder'
                and outbound_orders.batch_id = batch_outbound_orders.id
                and outbound_orders.deleted_at IS NULL
                and outbound_orders.warehouse_id = " . $warehouseId . "
            ) as commodity_count,
            (
                select COALESCE(COUNT(*), 0) from outbound_orders
                where outbound_orders.batch_id = batch_outbound_orders.id
                and outbound_orders.deleted_at IS NULL
                and outbound_orders.warehouse_id = " . $warehouseId . "
            ) as order_count"))
            ->whereHas('orders', function ($query) use ($warehouseId) {
                return $query->where('outbound_orders.warehouse_id', $warehouseId);
            })
            ->orderBy('id', 'desc');

        if ($queryState) {
            $batchQuery = $batchQuery->where('state', $queryState);
        }

        $batchOrders = $batchQuery->paginate(request('perPage', 20));
        return $this->response($batchOrders);
    }

    public function create(Request $request)
    {
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryIsMultiOrder = $request->input('queryIsMultiOrder');
        $queryHasPackage = $request->input('queryHasPackage');
        $queryShippingChannel = $request->input('queryShippingChannel');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $pageCount = $request->input('perPage', 50);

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
        $collect = $confirmedOrders->getCollection()->transform(function ($value) {
            $value->setAppends([]);
            return $value;
        });
        $confirmedOrders->setCollection($collect);

        return $this->response($confirmedOrders);
    }

    public function show($id)
    {
        $batchOrder = BatchOutboundOrder::with('orders.items.commodity')->find($id);
        $html = view('admin.batch-outbound-orders.show', compact('batchOrder'))->render();
        return response($html);
    }

    public function finish($id)
    {
        $batchOrder = BatchOutboundOrder::find($id);
        $batchOrder->runEvent('finish_sort');

        return $this->response();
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

        return $this->response();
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
                    throw new LogicException(__("exceptions.not-enough-inventory-for", ['key' => $order->orderId]));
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

        return $this->response();
    }
}
