<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\DimensionWithUnit;
use App\Exceptions\LogicException;
use App\MessageHelper;
use App\Models\OrderLogistics;
use App\OutboundOrder;
use App\Services\BackendTask\BTaskAdminOutboundOrdersDelete;
use App\Services\ExcelWriter\OutboundOrderWriter;
use Carbon\Carbon;
use DB;
use Illuminate\Http\Request;

class OutboundOrdersController extends BaseController
{
    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    public function search(Request $request)
    {
        // 扫描进来的原始orderID或Tracking
        $query1 = $request->input('query1');
        // 使用tracking规范自动调整的Tracking
        $query2 = $request->input('query2');

        $order = OutboundOrder::decideTrashed()
            ->with('items.commodity')
            ->where('orderId', $query1)
            ->orWhere('tracking_no', $query1)
            ->orWhere('orderId', $query2)
            ->orWhere('tracking_no', $query2)
            ->first();

        if (!$order) {
            return $this->response([], '未找到订单记录', 404);
        }

        if (is_null($request->input('skip-state-check')) && !$order->isState(OutboundOrder::STATE_SORTED)) {
            $humanState = $order->humanState();
            return $this->response([], '订单状态不正确，该订单状态为：' . $humanState, 422);
        }

        if ($request->input('source-from') == 'return-order-claim' && !$order->user->can_claim) {
            return $this->response([], __("exceptions.unactivated-return-order-service"), 422);
        }

        $data = $order->toArray();

        $newItems = [];

        foreach ($data['items'] as $item) {
            $exists = false;

            foreach ($newItems as $key => $newItem) {
                // 存在一样的商品 需要合并
                if ($newItem['commodity_id'] == $item['commodity_id']) {
                    $newItems[$key]['count'] += $item['count'];
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $newItems[] = $item;
            }
        }

        $data['items'] = $newItems;
        $data['width'] =  DimensionWithUnit::dimensionInUnit($data['width'], 'cm');
        $data['length'] =  DimensionWithUnit::dimensionInUnit($data['length'], 'cm');
        $data['height'] =  DimensionWithUnit::dimensionInUnit($data['height'], 'cm');

        return $this->response($data);
    }

    public function edit($id)
    {
        $order = OutboundOrder::withTrashed()->where('id', $id)->with(['items.commodity', 'shipTo'])->first();

        return $this->response($order);
    }

    public function show($id)
    {
        $json = request()->input('json');

        $order = OutboundOrder::withTrashed()->with('items.commodity')->find($id);

        if ($json) {
            return $this->response($order);
        }

        $html = view('admin.outbound-orders.show', compact('order'))->render();
        return response($html);
    }

    protected function dealCommonQueries(Request $request, bool $isQueryWarehouse)
    {
        $queryMultiOrderId = $request->input('queryMultiOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryState = $request->input('queryState');
        $queryChannel = $request->input('queryChannel');
        $queryShopName = $request->input('queryShopName');
        $queryIsMultiOrder = $request->input('queryIsMultiOrder');
        $queryDateRange = $request->input('queryDateRange');
        $queryRefNo = $request->input('queryRefNo');
        $queryTrackingStatus = $request->input('queryTrackingStatus', null);
        $SKU = $request->input('SKU');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $isOutOfStock = $request->input('isOutOfStock', false);

        $ordersQuery = OutboundOrder::query()
            ->orderBy('deleted_at', 'desc')
            ->orderBy('created_at', 'desc');

        if ($isQueryWarehouse) {
            $ordersQuery->where('warehouse_id', $warehouseId);
        }

        if ($SKU) {
            $commodities = Commodity::query()->select(['id'])->where('SKU', 'like', '%' . $SKU . '%')->orWhere('barCode', 'like', '%' . $SKU . '%')->get();
            if($commodities->isNotEmpty()) {
                $commodityIds = $commodities->pluck("id");
                $orderItems = \App\OrderItem::query()->select(['orderable_id'])->whereIn("commodity_id", $commodityIds)->where("orderable_type", OutboundOrder::class)->get();
                if($orderItems->isNotEmpty()) {
                    $orderableIds = $orderItems->pluck("orderable_id");
                    $ordersQuery->whereIn("id", $orderableIds);
                }
            }
        }

        if ($queryMultiOrderId) {
            $queryOrderIds = explode(',', $queryMultiOrderId);

            if (count($queryOrderIds) > 1) {
                $ordersQuery->where(function ($_query) use ($queryOrderIds) {
                    $_query->byMultiTrackings($queryOrderIds)->orWhereIn('erp_order_id', $queryOrderIds);
                });
            } else if (count($queryOrderIds) == 1) {
                $qOrderId = array_pop($queryOrderIds);
                $ordersQuery->where(function ($_query) use ($qOrderId) {
                    $_query->byTracking($qOrderId)->orWhere('erp_order_id', $qOrderId);
                });
            }
        }

        if ($queryRefNo) {
            $ordersQuery->byRefNo($queryRefNo);
        }

        if ($queryShopName) {
            $ordersQuery->where('shop_name', 'like', '%' . $queryShopName . '%');
        }

        if ($queryUserId) {
            $ordersQuery->where('user_id', $queryUserId);
        }

        if ($queryState) {
            if ($queryState == 'deleted') {
                $ordersQuery->onlyTrashed();
            } else {
                $ordersQuery->where('state', $queryState);
            }
        } else {
            $ordersQuery->withTrashed();
        }

        if ($queryChannel) {
            $ordersQuery->where('shipping_channel_key', $queryChannel);
        }

        if ($queryIsMultiOrder == 'true') {
            $ordersQuery->has('items', '>', 1);
        }

        if ($queryIsMultiOrder == 'false') {
            $ordersQuery->has('items', '=', 1);
        }

        if ($queryRefNo) {
            $ordersQuery->byRefNo($queryRefNo);
        }

        if ($queryTrackingStatus) {
            $ordersQuery->where('state', 'finished')
                ->where('delivery_info', $queryTrackingStatus);
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $ordersQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($isOutOfStock) {
            $outOfStockQuery = OutboundOrder::select('outbound_orders.orderId', 'outbound_orders.id', 'outbound_orders.user_id', 'outbound_orders.shipping_channel_key')
                ->leftJoin('order_items', function ($join) {
                    $join->on('order_items.orderable_id', '=', 'outbound_orders.id')
                        ->where('orderable_type', '=', "App\OutboundOrder");
                })
                ->leftJoin('commodity_warehouses', function ($join) use ($warehouseId) {
                    $join->on('commodity_warehouses.commodity_id', '=', 'order_items.commodity_id')
                        ->where('commodity_warehouses.warehouse_id', $warehouseId);
                })


                ->leftJoin('warehouses_storage_commodities', function ($join) use ($warehouseId) {
                    $join->on('warehouses_storage_commodities.commodity_id', '=', 'order_items.commodity_id')
                        ->where('warehouses_storage_commodities.warehouse_id', $warehouseId);
                })
                ->whereIn('outbound_orders.state', [
                    OutboundOrder::STATE_WAITING_FOR_SORT,
                ])
                ->where('order_items.count', '>', DB::raw('COALESCE((select sum(mounted_count) from warehouses_storage_commodities where deleted_at is null and commodity_id = order_items.commodity_id and warehouse_id = ' . $warehouseId . '), 0) - COALESCE(commodity_warehouses.sorting_count, 0)'));

            if ($queryUserId) {
                $outOfStockQuery->where('outbound_orders.user_id', $queryUserId);
            }

            $orderIds = $outOfStockQuery->groupBy(['outbound_orders.id'])->pluck('id');
            $ordersQuery->whereIn('id', $orderIds);
        }

        $returnParams = [];
        return [$ordersQuery, $returnParams];
    }

    public function index(Request $request)
    {
        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        $isQueryWarehouse = false;

        if (!$exportExcel || ($exportExcel && !$ids)) {
            $isQueryWarehouse = true;
        }

        list($ordersQuery, $qParams) = $this->dealCommonQueries($request, $isQueryWarehouse);

        if ($exportExcel) {
            if ($ids) {
                $ordersQuery->whereIn('id', explode(',', $ids));
            }

            return (new OutboundOrderWriter($ordersQuery->get(), '订单列表.csv'))->download();
        }

        $orders = $ordersQuery->paginate(request('perPage', 20));

        if ($orders->isNotEmpty()) {
            $hiddenAttribute = [
                'fule_rate',
                'service_charge_rate',
                'price_table',
                'prices_table',
                'has_volume_weight',
                'label_image_url'
            ];
            $orders->makeHidden($hiddenAttribute);
        }

        $orders = mb_convert_encoding( $orders->toArray(), 'UTF-8', 'UTF-8,GBK,GB2312,BIG5' );

        return response()->json([
            'data' => $orders,
            'meta' => [],
            'message' => '操作成功',
            'code' => 200,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }


    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        //如果没有选定任何一种可作废的状态，直接返回0。（前端也应该判断是否出现按钮）
        $currentState = $request->input('queryState');
        if (!$currentState || !in_array($currentState, OutboundOrder::adminCanDeleteStates())) {
            throw new LogicException('请先选择合适的状态。');
        } else {
            return $this->_spreadBatchCommonDeal($request, BTaskAdminOutboundOrdersDelete::class);
        }
    }

    /**
     * @param Request $request
     * @param $serviceClass
     * @return \Illuminate\Http\JsonResponse
     * @throws
     */
    protected function _spreadBatchCommonDeal(Request $request, $serviceClass)
    {
        $preCheck = $request->input('preCheck', true);
        $search = $request->all();  //目前仅仅是为了记录在task中，和实际搜索无关。
        $isQueryWarehouse = true;
        list($query, $qParams) = $this->dealCommonQueries($request, $isQueryWarehouse);
        $query->setEagerLoads([]);

        $serviceClass::validTargetsQuery($query);

        if ($preCheck) { //预检，只是返回可执行的单位的总数
            $totalTargetNum = $query->count();
            if ($totalTargetNum > $serviceClass::$maxTargetsNum)
                throw new LogicException('当前可执行的该类订单数目为' . $totalTargetNum . '，数目过大，请缩小筛选范围。');
        } else { //放入后台异步任务执行
            $originTargets = $query->pluck('id')->all();
            $service = $serviceClass::makeNew($originTargets, $this->currentUser(), ['search' => $search]);
            $service->dispatch();
            $totalTargetNum = $service->getTotalTargetNum();
        }

        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }

    public function changeShippingChannel(Request $request)
    {
        $orderId = $request->input('orderId');
        $commit = $request->input('commit');

        $order = null;
        $flushMessage = null;

        if ($commit) {
            if (0 === strpos($orderId, '420')) {
                $orderId = substr($orderId, 9);
            }

            $order = OutboundOrder::with('items')
                ->where(function ($query) use ($orderId) {
                    return $query->where('orderId', $orderId)
                        ->orWhere('tracking_no', $orderId);
                })
                ->first();

            if (!$order) {
                return $this->response([], '未查找到相应订单, 请核对订单号', 404);
            }
        }

        return $this->response(compact(
            'orderId',
            'flushMessage',
            'order'
        ));
    }

    public function changeOrderShippingChannel($id, Request $request)
    {
        $order = OutboundOrder::find($id);
        $newChannelKey = $request->input('newChannelKey');

        if (!$order) {
            return $this->response([], '未查找到订单', 404);
        }

        try {
            $order->changeShippingChannel($newChannelKey);
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        }

        MessageHelper::notifyShippingChannelChanged($order->user_id, $order->orderId, $order->tracking_no);
        return $this->response();
    }

    public function destroy($id)
    {
        $order = OutboundOrder::find($id);
        if ($order) {
            if ($order->adminCanDelete()) {
                $order->delete();
            } else {
                throw new LogicException('该订单目前状态已无法删除。');
            }
        }
        return $this->response();
    }
}
