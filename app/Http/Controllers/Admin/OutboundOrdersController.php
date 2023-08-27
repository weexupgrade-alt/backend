<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\DimensionWithUnit;
use App\Exceptions\LogicException;
use App\MessageHelper;
use App\OutboundOrder;
use App\Services\BackendTask\BTaskAdminOutboundOrdersDelete;
use App\Services\ExcelWriter\OutboundOrderWriter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

        // PAC_SS 渠道,未填写价格不允许执行扣费
        if ('PAC_SS' == $order->shipping_channel_key && !$order->getRawOriginal('price_table')) {
            throw new LogicException("订单：" . $order->orderId . ' 为 PAC_SS 渠道，未添加费用，不能扫描出库。');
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
        $order = OutboundOrder::withTrashed()->with(['items.commodity','shipTo'])->find($id);
        return $this->response($order->appendShowAttribute());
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

        $isOutOfStock = $request->input('isOutOfStock', null);
        if (is_numeric($isOutOfStock) && $isOutOfStock == 1) {
            $isOutOfStock = true;
        } elseif (is_numeric($isOutOfStock) && $isOutOfStock == 0) {
            $isOutOfStock = false;
        }

        $ordersQuery = OutboundOrder::query()
            ->orderBy('deleted_at', 'desc')
            ->orderBy('created_at', 'desc');

        if ($isQueryWarehouse) {
            $ordersQuery->where('warehouse_id', $warehouseId);
        }

        if ($SKU) {
            $querySkus = explode(',', $SKU);

            if (count($querySkus) > 1) {
                $commodities = Commodity::query()->select(['id'])->whereIn('SKU', $querySkus)->orWhereIn('barCode', $querySkus)->get();
            } else {
                $qSku = array_pop($querySkus);
                $commodities = Commodity::query()->select(['id'])->where('SKU', 'like', '%' . $qSku . '%')->orWhere('barCode', 'like', '%' . $qSku . '%')->get();
            }
            if ($commodities->isNotEmpty()) {
                $commodityIds = $commodities->pluck("id");
                $ordersQuery->whereHas('items', function ($query) use ($commodityIds) {
                    $query->whereIn('commodity_id', $commodityIds);
                });
            }
        }

        if ($queryMultiOrderId) {
            $queryOrderIds = explode(',', $queryMultiOrderId);

            if (count($queryOrderIds) > 1) {
                $ordersQuery->where(function ($_query) use ($queryOrderIds) {
                    $_query->byMultiTrackings($queryOrderIds)->orWhereIn('erp_order_id', $queryOrderIds);
                });
            } else {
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

        // 订单的 items 中，只要 count 数量相加大于 1，就表示该订单是多订单
        if ($queryIsMultiOrder != null) {
            // 统计出 大于 1 的有哪些订单，再 whereIn / whereNotIn 这些订单
            $selectMultiOrderId = function ($query) use ($warehouseId) {
                $query->select('id')->fromSub(function ($query) use ($warehouseId) {
                    $query->select('outbound_orders.id', DB::raw('sum(order_items.count::int) as total'))
                        ->from('outbound_orders')
                        ->where([ //筛选范围，避免统计过多订单
                            'outbound_orders.warehouse_id' => $warehouseId,
                            'outbound_orders.deleted_at' => null
                        ])
                        ->leftJoin('order_items', 'outbound_orders.id', '=', 'order_items.orderable_id')
                        ->groupBy('outbound_orders.id');
                }, 'a')->where('total', '>', 1);
            };
            $ordersQuery = $queryIsMultiOrder === 'true' ? $ordersQuery->whereIn('id', $selectMultiOrderId) : $ordersQuery->whereNotIn('id', $selectMultiOrderId);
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

        if (true === $isOutOfStock) {
            $ordersQuery->where('stock_sufficiency', false);
        } elseif (false === $isOutOfStock) {
            $ordersQuery->where('stock_sufficiency', true);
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

        $pagination = $this->paginate(
            $ordersQuery,
            request('page', 1),
            request('perPage', 20),
            [
                'fule_rate',
                'service_charge_rate',
                'price_table',
                'prices_table',
                'has_volume_weight',
                'label_image_url'
            ]
        );

        return $this->response($pagination);
    }


    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        //如果没有选定任何一种可作废的状态，直接返回0。（前端也应该判断是否出现按钮）
        $currentState = $request->input('queryState');
        if (!$currentState || !in_array($currentState, OutboundOrder::adminCanDeleteStates())) {
            throw new LogicException('请先选择合适的状态。');
        } else {
            return $this->spreadBatchCommonDeal($request, BTaskAdminOutboundOrdersDelete::class);
        }
    }

    /**
     * @param Request $request
     * @param $serviceClass
     * @return \Illuminate\Http\JsonResponse
     */
    protected function spreadBatchCommonDeal(Request $request, $serviceClass)
    {
        $preCheck = $request->input('preCheck', true);
        $search = $request->all();  //目前仅仅是为了记录在task中，和实际搜索无关。
        $isQueryWarehouse = true;
        list($query, $qParams) = $this->dealCommonQueries($request, $isQueryWarehouse);
        $query->setEagerLoads([]);

        $serviceClass::validTargetsQuery($query);

        if ($preCheck) { //预检，只是返回可执行的单位的总数
            $totalTargetNum = $query->count();
            if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
                throw new LogicException('当前可执行的该类订单数目为' . $totalTargetNum . '，数目过大，请缩小筛选范围。');
            }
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

        MessageHelper::notifyShippingChannelChanged($order->user_id, $order->orderId, $order->tracking_no, $order->warehouse_id);
        return $this->response();
    }

    public function destroy($id)
    {
        $order = OutboundOrder::find($id);
        if ($order) {
            if ($order->adminCanDelete()) {
                $order->delete();
            } else {
                throw new LogicException('该订单目前状态已无法删除，请联系至美通。');
            }
        }
        return $this->response();
    }
}
