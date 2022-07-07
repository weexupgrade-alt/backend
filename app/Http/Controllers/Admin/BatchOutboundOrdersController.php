<?php

namespace App\Http\Controllers\Admin;

use App\BatchOutboundOrder;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\OrderItem;
use App\OutboundOrder;
use App\Commodity;
use App\WarehousesStorageCommodity;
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

        $fileService = new ZFilesService();
        $labelLink = $fileService->batchPrintLabels($imageUrls);
        return redirect($labelLink);

        // $file = $this->imagesToPdf($imageUrls);
        // return redirect('/labels-dir/' . basename($file));
    }

    public function index(Request $request)
    {
        $warehouseId = Commodity::currentWarehouse();
        $queryState = $request->input('queryState', BatchOutboundOrder::STATE_SORTING);
        $batchQuery = BatchOutboundOrder::where('warehouse_id', $warehouseId)->orderBy('id', 'desc');

        if ($queryState) {
            $batchQuery = $batchQuery->where('state', $queryState);
        }

        $batchOrders = $batchQuery->paginate(request('perPage', 20));
        foreach ($batchOrders as $b) {
            $b->makeCachedOrderItemsCount(true);
        }
        return $this->response($batchOrders);
    }

    protected function arraySort($array, $keys, $sort = SORT_DESC) {
        $keysValue = [];
        foreach ($array as $k => $v) {
            $keysValue[$k] = $v[$keys];
        }
        array_multisort($keysValue, $sort, $array);
        return $array;
    }

    public function create(Request $request)
    {
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryIsMultiOrder = $request->input('queryIsMultiOrder');
        $queryHasPackage = $request->input('queryHasPackage');
        $queryShippingChannel = $request->input('queryShippingChannel');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $perPage     = $request->input('perPage',20);
        $page        = $request->input('page',1);

        $sql = "select \"orderId\",a.id,user_id,shipping_channel_key,count(b.count) as items_count from outbound_orders a
left join order_items b on a.id=b.orderable_id
where deleted_at is null and a.warehouse_id= $warehouseId and orderable_type='App\OutboundOrder' and a.state= 'waiting_for_sort'";

        if ($queryOrderId) {
            $sql = $sql . " and a.\"orderId\" like '%$queryOrderId%'";
        }

        if ($queryUserId) {
            $sql = $sql . " and a.user_id=$queryOrderId";
        }

        if ($queryShippingChannel) {
            $sql = $sql . " and a.shipping_channel_key='$queryShippingChannel'";
        }

        if ($queryHasPackage == 'true') {
            $sql = $sql . " and a.package_id!=0";
        } else if ($queryHasPackage == 'false') {
            $sql = $sql . " and a.package_id=0";
        }

        $count = ($page - 1) * $perPage;
        $sql = $sql . " group by a.\"orderId\",a.id,user_id,shipping_channel_key ";

        if ($queryIsMultiOrder == 'true') {
            $sql = $sql . " having count(b.count)>1";
        } else if ($queryIsMultiOrder == 'false') {
            $sql = $sql . " having count(b.count)=1";
        }

        $pageSql = $sql . " limit $perPage OFFSET $count";

        $totalSql = "select count(*) as total from ($sql) as a";
        $total = DB::select($totalSql);
        if($total){
            $total = $total[0]->total;
        }else {
            $total = 0;
        }

        $orders = DB::select($pageSql);
        foreach ($orders as $order){
            $orderItems = OrderItem::query()->where("orderable_id",$order->id)
                ->where('orderable_type', "App\OutboundOrder")
                ->get();

            $order->sufficiency = true;
            //计算仓库数量
            foreach ($orderItems as $item){
                $mountedCount = WarehousesStorageCommodity::query()->where("deleted_at",null)
                    ->where('warehouse_id',$warehouseId)
                    ->where('commodity_id',$item->commodity_id)
                    ->sum('mounted_count');

                $SortingCount = CommodityWarehouse::query()->where("deleted_at",null)
                    ->where('commodity_id',$item->commodity_id)
                    ->where('warehouse_id',$warehouseId)
                    ->where('commodity_id',$item->commodity_id)
                    ->sum('sorting_count');

                $left = $mountedCount - $SortingCount;
                if($item->count > $left){
                    $order->sufficiency = false;
                }
            }
        }
        // $this->arraySort($orders,"sufficiency");
        return $this->response(["data" => ["data" => $orders,"total" => $total]]);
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

            $warehouseId = null;
            foreach ($orders as $order) {
                if (is_null($warehouseId)) $warehouseId = $order->warehouse_id;
                if ($warehouseId !== $order->warehouse->id) {
                    throw new LogicException('批次只能从同一个仓库的订单中来创建。' . $warehouseId . ' | ' . $order->warehouse->id);
                }
                if ($order->stockOut()) {
                    throw new LogicException(__("exceptions.not-enough-inventory-for", ['key' => $order->orderId]));
                }
                $order->runEvent('sort');
            }
            $batch->warehouse_id = $warehouseId;
            $batch->save();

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
