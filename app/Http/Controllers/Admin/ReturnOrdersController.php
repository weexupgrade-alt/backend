<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InventoryLog;
use App\OrderItem;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\Sales\AliExpressService;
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
            return $this->response($items);
        }

        return $this->response(compact('queryOrderId1', 'items'));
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

        $orders = $orders_query->paginate(request('perPage', 20));

        return $this->response($orders);
    }

    public function show($id)
    {
        $order = ReturnOrder::withTrashed()->with('items.commodity')->find($id);
        $html = view('admin.return-orders.show', compact('order'))->render();
        return response($html);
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

    public function aliCharge($id, Request $request)
    {
        $item = OrderItem::find($id);

        $order = $item->orderable;

        if (!$order) {
            throw new LogicException("Return order not found.");
        }

        if ($order->source != ReturnOrder::SOURCE_ALI) {
            throw new LogicException("Not ali Return order.");
        }

        // 获取商品重量，长宽高
        $actualWeight = $request->json('actual_weight');
        $actualLength = $request->json('actual_length');
        $actualWidth  = $request->json('actual_width');
        $actualHeight = $request->json('actual_height');
        if (!$actualWeight || !$actualLength || !$actualWidth || !$actualHeight) {
            throw new LogicException("actual_weight,actual_length,actual_width,actual_height is required.");
        }

        // 变更对应商品的长宽高和重量
        $commodity = array_first($order->items)->commodity;

        if ($actualWeight) {
            $commodity->weight = $actualWeight;
        }
        if ($actualLength) {
            $commodity->length = $actualLength;
            $commodity->width  = $actualWidth;
            $commodity->height = $actualHeight;
        }
        $commodity->save();

        // 保存当次获取到的长宽高重量
        $order->extend_info = array_merge(
            $order->extend_info,
            [
                'actualWeight' => $actualWeight,
                'actualLength' => $actualLength,
                'actualWidth'  => $actualWidth,
                'actualHeight' => $actualHeight,
            ]);

        $order->savePriceTable();
        // 计费以及扣费
        $chargeManager = $order->getChargeManager();
        $chargeManager->setMeta(['warehouse_id' => $order->warehouse_id,]);
        $chargeManager->doCharge();

        // 回调ali接口 2.12
        $info  = $order->extend_info;
        $asnNo = isset($info['order']['asnNo']) ? $info['order']['asnNo'] : '';
        if ($asnNo) {
            $aliService = new AliExpressService();

            $params = [
                'storeCode'  => 'WMWHSE15',
                'locationID' => 'IL1',
                'asnlist'    => [
                    [
                        'asnNo' => $asnNo,
                    ],
                ],
            ];

            $aliService->orderSuccessCallback($params);
        } else {
            Helper::WriteLog('zipto_api_ali_request_error',"callback error: undefined asnNo, id:{$order->id}");
        }

        return $this->response();
    }
}
