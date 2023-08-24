<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\InventoryLog;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\ExcelWriter\ReturnOrderWriter;
use Illuminate\Http\Request;
use Carbon\Carbon;

class ReturnOrdersController extends BaseController
{
    public function putAway(Request $request)
    {
        // 扫描进来的原始orderID或Tracking
        $queryOrderId1 = $request->input('queryOrderId1');
        // 使用tracking规范自动调整的Tracking
        $queryOrderId2 = $request->input('queryOrderId2');
        $commit = $request->input('commit');

        $items = [];

        if ($commit && $queryOrderId1) {
            $order = ReturnOrder::with('items.commodity')->with('items.orderable')
                ->where('orderId', $queryOrderId1)
                ->orWhere('tracking_no', $queryOrderId1)
                ->orWhere('orderId', $queryOrderId2)
                ->orWhere('tracking_no', $queryOrderId2)
                ->first();
            if ($order) {
                $items = $order->items;
            }
            return $this->response($items);
        }

        return $this->response(compact('queryOrderId1', 'items'));
    }

    public function index(Request $request)
    {
        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryState = $request->input('queryState');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $queryDateRange = $request->input('queryDateRange');
        $ids = $request->input('ids', null);
        $reference = $request->input('reference');
        // 精准查询移除时间限制
        $removeTime = false;

        $orders_query = ReturnOrder::query()->withTrashed()
            ->where('warehouse_id', $warehouseId)
            ->orderBy('deleted_at', 'desc')
            ->orderBy('id', 'desc');

        if ($queryOrderId) {
            $queryOrderIds = explode(',', $queryOrderId);

            if (count($queryOrderIds) > 1) {
                $orders_query->where(function ($query) use ($queryOrderIds) {
                    $query->whereIn('orderId', $queryOrderIds)
                        ->orWhereIn('tracking_no', $queryOrderIds);
                });
            } else {
                $qOrderId = array_pop($queryOrderIds);
                $orders_query->where(function ($query) use ($qOrderId) {
                    $query->where('orderId', $qOrderId)
                        ->orWhere('tracking_no', $qOrderId);
                });
            }
            // 根据订单查找，属于精确查找，不用限制时间了
            $removeTime = true;
        }

        if ($queryUserId) {
            $orders_query->where('user_id', $queryUserId);
            // 根据用户id查找，属于精确查找，不用限制时间了
            $removeTime = true;
        }

        if ($queryState) {
            if ($queryState == 'delete') {
                $orders_query->whereNotNull('deleted_at');
            } else {
                $orders_query->where('state', $queryState);
            }
        }

        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to   = Carbon::parse($endDate)->endOfDay();
            $orders_query->whereBetween('created_at', [$from, $to]);
            $removeTime = true;
        }

        if ($reference) {
            $orders_query->where('ref_no', $reference);
        }

        if ($exportExcel) {
            if ($ids) {
                $orders_query->whereIn('id', explode(',', $ids));
            }
            /**
             * 在这里做下查询限制：如果用户提交条件没有关于时间的筛选，那么默认查询最近3个月的单，
             * 如果用户提交的有时间筛选，那么判断时间是否大于3个月，如果超过3个月则给个提示，不能超过3个月。
             * 此功能前端暂时没有关于时间的筛选，直接查询最近三个月的数据进行导出
             */
            if (!$removeTime) {
                $orders_query->where('created_at', '<', now())->where('created_at', '>', now()->startOfDay()->subMonths(3));
            }
            return (new ReturnOrderWriter($orders_query->get(), '退件订单列表.csv'))->download();
        }
        $orders = $orders_query->paginate(request('perPage', 20));

        return $this->response($orders);
    }

    public function show($id)
    {
        $order = ReturnOrder::withTrashed()->with(['items.commodity','shipFrom'])->find($id);
        return $this->response($order->toArray());
    }

    public function claim(Request $request)
    {
        $id = $request->input('id');
        $commodities = $request->input('commodities');

        $order = OutboundOrder::find($id);

        if (!$order->user->can_claim) {
            return $this->response([], __("exceptions.unactivated-return-order-service"), 422);
        }

        $res = [];

        \DB::transaction(function () use ($order, $commodities, &$res) {
            $transferCount = 0;
            foreach ($commodities as $commodityData) {
                $commodity =  Commodity::query()->find($commodityData['id']);
                $transferCount += $commodity->transferCount = $commodityData['count'];

                $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_CLAIM);
                $manager->setExternalData(['warehouse_id' => $order->warehouse_id]);
                $manager->setMeta($order->orderId);
                $manager->doInventory();
                $res[$commodity->id] = $manager->result;
            }

            // 指定使用退件订单类型的扣费
            $order->chargeOrderType = OutboundOrder::TYPE_RETURN_ORDER;
            $order->transferCount = $transferCount;
            $chargeManager = $order->getChargeManager();
            $chargeManager->setMeta(['warehouse_id' => $order->warehouse_id]);
            $chargeManager->doCharge();
        });

        return $this->response($res);
    }
}
