<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\InventoryLog;
use App\OutboundOrder;
use App\ReturnOrder;
use Illuminate\Http\Request;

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
            return response()->json($items);
        }

        return view('admin.return-orders.put-away', compact('queryOrderId', 'items'));
    }

    public function index(Request $request)
    {
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryState = $request->input('queryState');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $orders_query = ReturnOrder::query()->withTrashed()
            ->where('warehouse_id', $warehouseId)
            ->orderBy('deleted_at', 'desc')
            ->orderBy('id', 'desc');

        if ($queryOrderId) {
            $orders_query->where('orderId', $queryOrderId)->orWhere('tracking_no', $queryOrderId);
        }

        if ($queryUserId) {
            $orders_query->where('user_id', $queryUserId);
        }

        if ($queryState) {
            if ($queryState == 'delete') {
                $orders_query->whereNotNull('deleted_at');
            } else {
                $orders_query->where('state', $queryState);
            }
        }

        $orders = $orders_query->paginate(50);
        return view('admin.return-orders.index', compact(
            'orders',
            'ordersCount',
            'queryOrderId',
            'queryUserId',
            'queryState',
            'warehouseId'
        ));
    }

    public function show($id)
    {
        $order = ReturnOrder::withTrashed()->with('items.commodity')->find($id);
        $html = view('admin.return-orders.show', compact('order'))->render();
        return response()->json($html);
    }

    public function getClaim()
    {
        return view('admin.return-orders.claim');
    }

    public function claim(Request $request)
    {
        $id = $request->input('id');
        $commodities = $request->input('commodities');

        $order = OutboundOrder::find($id);

        if (!$order->user->can_claim) {
            throw new LogicException('用户未开通退件认领功能');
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
            $chargeManager->doCharge();
        });

        return response()->json($res);
    }
}
