<?php

namespace App\Http\Controllers\Admin;

use App\BatchOutboundOrder;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\OrderItem;
use App\OutboundOrder;
use App\Commodity;
use App\Helper;
use App\Services\ExcelReader\BulkOutboundOrderBillToThirdReader;
use App\WarehousesStorageCommodity;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\ZFilesService;
use DB;
use App\Traits\ImagesToPdf;

class BatchOutboundOrdersController extends BaseController
{
    use ImagesToPdf;

    /**
     * @param Request $request
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Http\RedirectResponse|\Illuminate\Routing\Redirector
     * @throws LogicException
     * 打印标签
     */
    public function printLabels(Request $request)
    {
        Helper::writeLog('BatchPrintLabel', '进入到控制器-'.date('Y-m-d H:i:s'));
        $ids = $request->input('ids');
        $orders = OutboundOrder::with([
                'items',
                'items.commodity',
                'items.commodity.warehouseStorage' => function($query) {
                    $query->orderBy('warehouse_id', 'desc');
                }
            ])
            ->whereIn('batch_id', $ids)
            ->get();

        Helper::writeLog('BatchPrintLabel', '订单查询完成-'.date('Y-m-d H:i:s'));
        $orders = $orders->sortBy('sortIndex');
        Helper::writeLog('BatchPrintLabel', '订单排序完成-'.date('Y-m-d H:i:s'));

        $imageUrls = $orders->map(function ($order) {
            return $order->sort_image_urls;
        })->flatten()->all();

        Helper::writeLog('BatchPrintLabel', '图片地址处理完成-'.date('Y-m-d H:i:s'));

        if (empty($imageUrls)) {
            throw new LogicException('no labels found.');
        }

        $fileService = new ZFilesService();
        $labelLink = $fileService->batchPrintLabels($imageUrls);
        Helper::writeLog('BatchPrintLabel', '文件服务请求完成-'.date('Y-m-d H:i:s'));
        return redirect($labelLink);
    }

    public function index(Request $request)
    {
        $warehouseId = Commodity::currentWarehouse();
        $queryState = $request->input('queryState', BatchOutboundOrder::STATE_SORTING);
        $type = $request->input('type', 'outbound_order');
        $batchQuery = BatchOutboundOrder::where('warehouse_id', $warehouseId)->orderBy('id', 'desc');

        if ($queryState) {
            $batchQuery = $batchQuery->where('state', $queryState);
        }
        if ($type == 'outbound_order') {
            $batchQuery = $batchQuery->where('batchable_type', OutboundOrder::class);
        } else {
            $batchQuery = $batchQuery->where('batchable_type', BulkOutboundOrder::class);
        }

        $batchOrders = $batchQuery->paginate(request('perPage', 20));
        foreach ($batchOrders as $b) {
            $b->makeCachedOrderItemsCount(true);
        }
        return $this->response($batchOrders);
    }


    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * 小包待分拣订单
     */
    public function create(Request $request)
    {

        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryIsMultiOrder = $request->input('queryIsMultiOrder');
        $queryHasPackage = $request->input('queryHasPackage');
        $queryShippingChannel = $request->input('queryShippingChannel');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $perPage     = $request->input('perPage',20);
        $page        = $request->input('page',1);

        $sql = "select \"orderId\",a.id,user_id,stock_sufficiency,shipping_channel_key from outbound_orders a
where deleted_at is null and a.warehouse_id= $warehouseId  and a.state= 'waiting_for_sort'";

        if($queryIsMultiOrder == 'true'){
            $sql = "select \"orderId\",id,user_id,stock_sufficiency,shipping_channel_key from outbound_orders
where id in
(
	select orderable_id from order_items
	where orderable_type ='App\OutboundOrder' and orderable_id in (select id from outbound_orders where deleted_at is null and warehouse_id= 1  and state= 'waiting_for_sort'";
        }

        if ($queryOrderId) {
            $sql = $sql . " and \"orderId\" like '%$queryOrderId%'";
        }

        if ($queryUserId) {
            $sql = $sql . " and user_id=$queryUserId";
        }

        if ($queryShippingChannel) {
            $sql = $sql . " and shipping_channel_key='$queryShippingChannel'";
        }

        if ($queryHasPackage == 'true') {
            $sql = $sql . " and package_id!=0";
        } else if ($queryHasPackage == 'false') {
            $sql = $sql . " and package_id=0";
        }

        $sql = $sql . " order by stock_sufficiency desc ";
        $count = ($page - 1) * $perPage;

        $pageSql = $sql . "limit $perPage OFFSET $count";
        if($queryIsMultiOrder == 'true'){
            $pageSql = $sql.  ") group by orderable_id having count(count)>1 limit $perPage OFFSET $count)";
            $sql = $sql. ") group by orderable_id having count(count)>1 )";
        }

        $totalSql = "select count(*) as total from ($sql) as a";
        $total = DB::select($totalSql);
        if($total){
            $total = $total[0]->total;
        }else {
            $total = 0;
        }

        $orders = DB::select($pageSql);
        foreach ($orders as $order){
            $order->sufficiency = false;
            if (true === $order->stock_sufficiency) {
                $order->sufficiency = true;
            }
        }
        return $this->response(["data" => ["data" => $orders,"total" => $total]]);
    }

    public function show($id)
    {
        $batchOrder = BatchOutboundOrder::find($id);
        $html = view('admin.batch-outbound-orders.show', compact('batchOrder'))->render();
        return response($html);
    }


    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * 大宗待分拣订单
     */
    public function bulk_wait_sort(Request $request)
    {
        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $type = $request->input('type'); //类型，必填
        if (!BulkOutboundOrder::is_third_static($type)){
            return $this->response([], '类型错误,请传入 customer_label 或 bill_to_third', 400);
        }
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $query = BulkOutboundOrder::where('warehouse_id', $warehouseId)
            ->where('state', BulkOutboundOrder::STATE_WAITING_FOR_SORT)
            ->where('type', $type);
        if ($queryOrderId) {
            $query = $query->where('orderId', 'like', "%$queryOrderId%");
        }
        if ($queryUserId) {
            $query = $query->where('user_id', $queryUserId);
        }
        $query = $query->orderBy('stock_sufficiency', 'desc');

        $orders = $query->paginate(request('perPage', 20));
        return $this->response($orders);
    }


    /**
     * @param $id
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     * 分拣完成
     */
    public function finish($id)
    {
        $batchOrder = BatchOutboundOrder::find($id);
        $batchOrder->runEvent('finish_sort');

        return $this->response();
    }


    /**
     * @param $id
     * @return \Illuminate\Http\JsonResponse
     * 撤销分拣
     */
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

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     * 小包的创建分拣批次
     */
    public function store(Request $request)
    {
        $ids = $request->input('ids', []);

        if (empty($ids)) {
            throw new LogicException('批次订单为空 无法创建');
        }
        $orders = OutboundOrder::whereIn('id', $ids)->get();

        DB::transaction(function () use ($orders, $ids) {
            $batch = new BatchOutboundOrder();
            $batch->batchable_type = OutboundOrder::class;
            $batch->save();

            $batch->orders()->saveMany($orders);

            $warehouseId = null;
            foreach ($orders as $order) {
                if (is_null($warehouseId)) $warehouseId = $order->warehouse_id;
                if ($warehouseId !== $order->warehouse->id) {
                    throw new LogicException('批次只能从同一个仓库的订单中来创建。' . $warehouseId . ' | ' . $order->warehouse->id);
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


    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     * 创建分拣批次
     */
    public function bulk_store(Request $request)
    {
        $ids = $request->input('ids', []);

        if (empty($ids)) {
            throw new LogicException('批次订单为空 无法创建');
        }
        $orders = BulkOutboundOrder::whereIn('id', $ids)->get();

        // todo: 在这里调打印订单，先打印订单，如果订单打印失败，不允许分拣

        DB::transaction(function () use ($orders, $ids) {
            $batch = new BatchOutboundOrder();
            $batch->batchable_type = BulkOutboundOrder::class;
            $batch->save();

            $batch->orders()->saveMany($orders);

            $warehouseId = null;
            foreach ($orders as $order) {
                if (is_null($warehouseId)) $warehouseId = $order->warehouse_id;
                if ($warehouseId !== $order->warehouse->id) {
                    throw new LogicException('批次只能从同一个仓库的订单中来创建。' . $warehouseId . ' | ' . $order->warehouse->id);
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

    /**
     * 大宗打印标签
     */
    public function bulkPrintLabels(Request $request)
    {
        Helper::writeLog('BatchPrintLabel', '进入到控制器-'.date('Y-m-d H:i:s'));
        $ids = $request->input('ids');
        return redirect('hell-world');
    }
}
