<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\InventoryException;
use App\OutboundOrder;
use App\PackingMaterial;
use App\Services\WeChatService;
use App\ShippingChannel;
use App\WxUser;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Exceptions\UserStatementException;
use App\Exceptions\LogicException;
use App\Exceptions\ChargeException;

class ScanOrderController extends BaseController
{
    public function index()
    {
        return view('admin.scan-order.index');
    }

    public function unchargedOrders(Request $request)
    {
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $ordersQuery = OutboundOrder::orderBy('id', 'desc')
            ->where('state', OutboundOrder::STATE_UNCHARGED)
            ->where('warehouse_id', $warehouseId);

        if ($queryOrderId) {
            $ordersQuery->where('orderId', 'like', '%' . $queryOrderId . '%');
        }

        if ($queryUserId) {
            $ordersQuery->where('user_id', $queryUserId);
        }

        $orders = $ordersQuery->paginate(50);
        return view('admin.scan-order.uncharged-orders', compact(
            'orders',
            'queryOrderId',
            'queryUserId',
            'warehouseId'
        ));
    }

    public function batchCharge(Request $request)
    {
        $ids = $request->json('ids');

        $res = [
            'success' => 0,
            'fail' => 0
        ];

        foreach ($ids as $id) {
            $order = OutboundOrder::find($id);

            try {
                $order->charge();
                $res['success'] += 1;
            } catch (ChargeException | UserStatementException | LogicException  | InventoryException $e) {
                $res['fail'] += 1;
            }
        }

        foreach ($ids as $id) {
            $order = OutboundOrder::find($id);
            $this->sendWeChatTpl($order);
        }

        return response()->json($res);
    }

    public function confirmWeight($id, Request $request)
    {
        $order = OutboundOrder::find($id);
        $channelName = $order->shipping_channel_key;
        $actualWeight = $request->json('actual_weight');

        $channel = ShippingChannel::get($channelName);

        return response()->json($channel->weightAvailable($channel->weightConvert($actualWeight)));
    }

    public function update($id, Request $request)
    {
        $order = OutboundOrder::find($id);

        //检查商品重量是否匹配渠道要求
        $actualWeight = $request->json('actual_weight');

        // ZIPTO_USPS渠道 客户传的重量与实际重量 取大的重量为扫描重量
        // 因为出口易以客户传的重量扣费
        if ($order->shipping_channel_key == "ZIPTO_USPS" && $order->weight) {
            $actualWeight = max($actualWeight, $order->weight);
        }

        $actualLength = $request->json('actual_length');
        $actualWidth  = $request->json('actual_width');
        $actualHeight = $request->json('actual_height');

        if ($actualWeight > pow(10, 8) || $actualHeight > pow(10, 8) || $actualWidth > pow(10, 8) || $actualLength > pow(10, 8)) {
            throw new LogicException('长宽高、重量的最大值为100,000,000. 请检查是否超出最大值.');
        }

        $order->validateOrderItems();
        $order->validateShippingChannel(true, [
            'width' => $actualWidth,
            'length' => $actualLength,
            'height' => $actualHeight,
            'weight' => $actualWeight,
        ]);

        $material = null;
        $materialId = $request->json('material_id', "");

        if (!$materialId && $order->is_package) {
            return response()->json(['message' => '客户要求包材'], 404);
        } elseif ($materialId) {
            $material = PackingMaterial::find($materialId);
        }

        if ($material) {
            $order->packing_charge = $material->charge;
            $order->actual_height = $material->height;
            $order->actual_width = $material->width;
            $order->actual_length = $material->length;
            $order->package_id = $material->id;
            $order->dimension_unit = 'in';
        } else {
            $order->packing_charge = 0;
            $order->package_id = 0;
        }

        $order->actual_weight = $actualWeight;
        $order->actual_length = $actualLength;
        $order->actual_width = $actualWidth;
        $order->actual_height = $actualHeight;

        // 保存扫码出库完成时间
        $order->scan_order_at  = \Carbon\Carbon::now();
        $order->dimension_unit = 'cm';
        $order->save();

        if ($order->canRunEvent('check_finish')) {
            $order->runEvent('check_finish');
        }

        return response()->json($order);
    }

    public function applyPackingMaterial($id, Request $request)
    {
        $materialId = $request->json('material_id');
        $material   = PackingMaterial::find($materialId);

        if (!$material) {
            throw new LogicException('包材不存在 请重新选择包材');
        }

        $order = OutboundOrder::find($id);
        $order->packing_charge = $material->charge;

        $order->actual_height = $material->height;
        $order->actual_width = $material->width;
        $order->actual_length = $material->length;
        $order->dimension_unit = 'in';

        $order->save();

        return response()->json($order);
    }

    public function charge($id)
    {
        $order = OutboundOrder::find($id);

        try {
            $order->charge();
        } catch (ChargeException | UserStatementException | InventoryException | LogicException $e) {
            if ($order->canRunEvent('deduce_failed')) {
                $order->runEvent('deduce_failed');
            }
            $order->changedErrorOrder($e->getMessage());
            throw new LogicException($e->getMessage() . '，订单已进入未扣费状态。');
        }
        $this->sendWeChatTpl($order);
        return response()->json(['message' => '添加待扣费队列成功']);
    }

    public function revert($id, Request $request)
    {
        $order = OutboundOrder::find($id);
        if (!$order->canRunEvent('check_revert')) {
            throw new LogicException('订单不是未扣费状态');
        }

        $order->runEvent('check_revert');

        if ($request->isJson()) {
            return response()->json();
        }

        return back()->with('message', '撤销成功');
    }

    private function sendWeChatTpl($order)
    {
        try {
            $wxUser = WxUser::where('user_id', $order->user_id)->first();

            if ($wxUser) {
                $wechatService = new WeChatService();
                //查找订单商品 出库数量 及库存数
                $items = $order->items()->get();
                $product = '';
                $count = '';
                $storage = '';
                foreach ($items as $item) {
                    $commodity = Commodity::find($item->commodity_id);

                    $product .= $commodity->declareChineseName . ",";
                    $count .= $item->count . ",";
                    $storage .= $commodity->stackCountByWarehouse($order->warehouse_id) + $commodity->rackCountByWarehouse($order->warehouse_id) . ",";
                }

                $params = [
                    "first" => ["value" => '你的商品已出库成功。'],
                    "keyword1" => ["value" => $order->user->username],
                    "keyword2" => ["value" => Carbon::now()->toDateTimeString()],
                    "keyword3" => ['value' => rtrim($product, ',')],
                    "keyword4" => ["value" => rtrim($count, ',')],
                    "keyword5" => ["value" => rtrim($storage, ',')],
                    'remark' => ["value" => '']
                ];

                $templateId = config('weixin.template.outbound_order_notice');
                $wechatService->sendTpl($templateId, $params, $wxUser->openid);
            }
        } catch (\Exception $exception) {
            Helper::custom_logs('send_error', "Bulk:" . $exception->getMessage());
        }
    }
}
