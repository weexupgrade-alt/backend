<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\DimensionWithUnit;
use App\MessageHelper;
use App\Services\ExcelWriter\OutboundOrderWriter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Excel;

class OutboundOrdersController extends BaseController
{
    public function search(Request $request)
    {
        // 扫描进来的原始orderID或Tracking
        $query1 = $request->input('query1');
        // 使用tracking规范自动调整的Tracking
        $query2 = $request->input('query2');

        $order = OutboundOrder::decideTrashed()->with('items.commodity.rack')
            ->where('orderId', $query1)
            ->orWhere('tracking_no', $query1)
            ->orWhere('orderId', $query2)
            ->orWhere('tracking_no', $query2)
            ->first();

        if (!$order) {
            return response()->json(['message' => '未找到订单记录'], 404);
        }

        if (is_null($request->input('skip-state-check')) && !$order->isState(OutboundOrder::STATE_SORTED)) {
            $humanState = $order->humanState();
            return response()->json(['message' => '订单状态不正确，该订单状态为：' . $humanState], 422);
        }

        if ($request->input('source-from') == 'return-order-claim' && !$order->user->can_claim) {
            throw new LogicException('用户未开通退件认领功能');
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

        return response()->json($data);
    }

    public function edit($id)
    {
        $order = OutboundOrder::withTrashed()->where('id', $id)->with(['items.commodity', 'shipTo'])->first();
        return view('admin.outbound-orders.edit', compact('order'));
    }

    public function show($id)
    {
        $order = OutboundOrder::withTrashed()->with('items.commodity')->find($id);
        $html = view('admin.outbound-orders.show', compact('order'))->render();
        return response()->json($html);
    }

    public function index(Request $request)
    {
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryState = $request->input('queryState');
        $queryChannel = $request->input('queryChannel');
        $queryShopName = $request->input('queryShopName');
        $queryIsMultiOrder = $request->input('queryIsMultiOrder');
        $queryDateRange = $request->input('queryDateRange');
        $exportExcel = $request->input('exportExcel', false);
        $queryRefNo = $request->input('queryRefNo');
        $SKU = $request->input('SKU');
        $ids = $request->input('ids', null);
        $queryTrackingStatus = $request->input('queryTrackingStatus', null);
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $ordersQuery = OutboundOrder::query()
            ->where('warehouse_id', $warehouseId)
            ->orderBy('deleted_at', 'desc')
            ->orderBy('created_at', 'desc');

        if ($SKU) {
            $ordersQuery->whereHas('items.commodity', function ($query) use ($SKU) {
                $query->where('SKU', 'like', '%' . $SKU . '%')->orWhere('barCode', 'like', '%' . $SKU . '%');
            });
        }

        if ($queryOrderId) {
            $ordersQuery->byTracking($queryOrderId);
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
                $ordersQuery->whereNotNull('deleted_at');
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
            $date = Carbon::now()->subDays(3)->toDateString();
            $ordersQuery->where('state', 'finished')->where('delivery_info', '!=', '送达')->where('scan_order_at', '<', $date);
        }

        $startDate = null;
        $endDate = null;

        if ($exportExcel) {
            if ($ids) {
                $ordersQuery->whereIn('id', explode(',', $ids));
            }

            return (new OutboundOrderWriter($ordersQuery->get(), '订单列表.csv'))->download();
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $ordersQuery->whereBetween('created_at', [$from, $to]);
        }

        $orders = $ordersQuery->paginate(50);

        return view('admin.outbound-orders.index', compact(
            'orders',
            'queryOrderId',
            'queryUserId',
            'queryState',
            'queryChannel',
            'queryIsMultiOrder',
            'queryDateRange',
            'queryShopName',
            'startDate',
            'endDate',
            'queryRefNo',
            'SKU',
            'queryTrackingStatus',
            'warehouseId'
        ));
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
                $flushMessage = [
                    'content' => '未查找到相应订单 请核对订单号',
                    'type' => 'danger'
                ];
            }
        }

        return view('admin.outbound-orders.change-shipping-channel', compact(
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
            request()->session()->flash('message', '未查找到订单');
            request()->session()->flash('alert-class', 'danger');
            return back();
        }

        try {
            $order->changeShippingChannel($newChannelKey);
        } catch (LogicException $e) {
            request()->session()->flash('message', $e->getMessage());
            request()->session()->flash('alert-class', 'danger');
            return back();
        }

        MessageHelper::notifyShippingChannelChanged($order->user_id, $order->orderId, $order->tracking_no);
        request()->session()->flash('message', '变更成功');
        return back();
    }

    public function destroy($id)
    {
        $order = OutboundOrder::find($id);
        $order->delete();
        return back()->with('message', '订单已作废');
    }
}
