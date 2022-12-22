<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\InventoryException;
use App\OutboundOrder;
use App\PackingMaterial;
use App\Services\WeChatService;
use App\WxUser;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Exceptions\UserStatementException;
use App\Exceptions\LogicException;
use App\Exceptions\ChargeException;

class ScanOrderController extends BaseController
{
    public function unchargedOrders(Request $request)
    {
        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $ordersQuery = OutboundOrder::query()
            ->orderBy('charged_failed_at', 'desc')
            ->orderBy('id', 'desc')
            ->where('state', OutboundOrder::STATE_UNCHARGED)
            ->where('warehouse_id', $warehouseId);

        if ($queryOrderId) {
            $ordersQuery->where('orderId', 'like', '%' . $queryOrderId . '%');
        }

        if ($queryUserId) {
            $ordersQuery->where('user_id', $queryUserId);
        }

        $orders = $ordersQuery->paginate(request('perPage', 20));

        if ($orders->isNotEmpty()) {
            $collect = $orders->getCollection()->makeHidden([
                'fule_rate',
                'service_charge_rate',
                'price_table',
                'prices_table',
                'has_volume_weight',
            ]);
            $orders = $orders->setCollection($collect);
        }

        foreach ($orders as $order) {
            // PAC_SS 渠道,未填写价格不允许执行扣费
            if ('PAC_SS' == $order->shipping_channel_key && !$order->getRawOriginal('price_table')) {
                throw new LogicException("订单：".$order->orderId.' 为 PAC_SS 渠道，未添加费用，不能扫描出库。');
            }
        }

        return $this->response($orders);
    }

    public function batchCharge(Request $request)
    {
        $ids = $request->json('ids');
        // from_scan 0:批量扣费 1:扫描出库 目前暂无用途
        $from_scan  = $request->json('is_from_scan', 0);
        $res = [
            'success' => 0,
            'fail' => 0
        ];

        foreach ($ids as $id) {
            $order = OutboundOrder::find($id);
            if (empty($order)) { //扫描页面可能提交两个数据源的订单，如果找不到，跳过
                $res['fail'] += 1;
                continue;
            }

            // PAC_SS 渠道,未填写价格不允许执行扣费
            if ('PAC_SS' == $order->shipping_channel_key && !$order->getRawOriginal('price_table')) {
                throw new LogicException("订单：".$order->orderId.' 为 PAC_SS 渠道，未添加费用，不能扣费。');
            }

            try {
                $order->charge();
                $res['success'] += 1;
                // 暂时不处理微信发送模板消息的问题 https://github.com/zipto/backend-app/issues/556
                // $this->sendWeChatTpl($order);
            } catch (ChargeException | UserStatementException | LogicException  | InventoryException $e) {
                $res['fail'] += 1;
            }
        }

        return $this->response($res);
    }

    public function update($id, Request $request)
    {
        $order = OutboundOrder::decideTrashed()->find($id);

        if (!$order) {
            throw new LogicException("Order not found.");
        }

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
        if (!$actualWeight || !$actualWidth || !$actualHeight) {
            $actualLength = $actualWidth = $actualHeight = null;
        }
        // 长边取最长边
        $maxLength = max($actualLength, $actualWidth, $actualHeight);
        if ($actualLength != $maxLength) {
            $scanParams = [$actualLength, $actualWidth, $actualHeight];
            rsort($scanParams);
            list($actualLength, $actualWidth, $actualHeight) = $scanParams;
        }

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
            return $this->response([], '客户要求包材', 404);
        } elseif ($materialId) {
            $material = PackingMaterial::find($materialId);
        }

        \DB::transaction(function () use (&$order, $material, $actualWeight, $actualLength, $actualWidth, $actualHeight) {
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

            // 恢复已删除的订单
            if (!is_null($order->deleted_at)) {
                $order->restore();
            }

            if ($order->canRunEvent('check_finish')) {
                $order->runEvent('check_finish');
            }
        });

        return $this->response($order);
    }

    public function applyPackingMaterial($id, Request $request)
    {
        $materialId = $request->json('material_id');
        $material   = PackingMaterial::find($materialId);

        if (!$material) {
            throw new LogicException(__("exceptions.package-not-found"));
        }

        $order = OutboundOrder::decideTrashed()->find($id);
        $order->packing_charge = $material->charge;

        $order->actual_height = $material->height;
        $order->actual_width = $material->width;
        $order->actual_length = $material->length;
        $order->dimension_unit = 'in';

        $order->save();

        return $this->response($order);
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
        return $this->response([], '添加待扣费队列成功');
    }

    public function revert($id, Request $request)
    {
        $order = OutboundOrder::find($id);
        if (!$order->canRunEvent('check_revert')) {
            throw new LogicException('订单不是未扣费状态');
        }

        $order->runEvent('check_revert');

        return $this->response();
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
                    $count   .= $item->count . ",";
                    $storage .=  $commodity->totalCountByWarehouse($order->warehouse_id) . ",";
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
            Helper::WriteLog('send_error', "Bulk:" . $exception->getMessage());
        }
    }
}
