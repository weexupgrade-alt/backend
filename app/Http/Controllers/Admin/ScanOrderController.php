<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\InventoryException;
use App\Http\Requests\Admin\ScanOrderController\UnchargedOrdersRequest;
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
use App\Models\RobotOrderJobTask;

class ScanOrderController extends BaseController
{
    public function unchargedOrders(UnchargedOrdersRequest $request)
    {
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $ordersQuery = OutboundOrder::query()
            ->orderBy('charged_failed_at', 'desc')
            ->orderBy('id', 'desc')
            ->where('state', OutboundOrder::STATE_UNCHARGED)
            ->where('warehouse_id', $warehouseId);

        if ($queryOrderId) {
            $ordersQuery->where('orderId', $queryOrderId);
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

        return $this->response($orders);
    }

    /**
     * @whj-notice: 需要合并大宗的批量扣费
     */
    public function batchCharge(Request $request)
    {
        $ids = $request->json('ids');
        // from_scan 0:批量扣费 1:扫描出库 目前暂无用途
        $from_scan  = $request->json('is_from_scan', 0);
        $res = [
            'success' => 0,
            'fail' => count($ids) // 找不到的订单不会出现在下面的循环
        ];

        OutboundOrder::whereIn('id', $ids)->chunk(100, function ($orders) use (&$res) {
            foreach ($orders as $order) {
                try {
                    $order->charge();
                    $res['success'] += 1;
                    $res['fail'] -= 1;
                    // 暂时不处理微信发送模板消息的问题 https://github.com/zipto/backend-app/issues/556
                    // $this->sendWeChatTpl($order);
                } catch (ChargeException | UserStatementException | LogicException  | InventoryException $e) {
                    Helper::WriteLog('batch_charge', "OutbountOrderId:{$order->id},{$e->getMessage()}");
                    continue;
                }
            }
        });

        return $this->response($res);
    }


    /**
     * @whj-notice: 需要合并大宗的 update 进来
     */
    public function update($id, Request $request)
    {
        /** @var OutboundOrder $order */
        $order = OutboundOrder::decideTrashed()->find($id);

        if (!$order) {
            throw new LogicException("Order not found.");
        }

        $request->validate([
            'actual_weight' => 'required|numeric|gt:0', //必填
            'actual_length' => 'nullable|numeric|gt:0', //选填
            'actual_width' => 'nullable|numeric|gt:0', //选填
            'actual_height' => 'nullable|numeric|gt:0', //选填
        ], [], [
            'actual_weight' => '出库重量',
            'actual_length' => '出库长度',
            'actual_width' => '出库宽度',
            'actual_height' => '出库高度'
        ]);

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


        if (!$actualLength || !$actualWidth || !$actualHeight) {
            //如果实际长宽高未填写，且渠道要求必填，抛出异常
            // if($order->has_volume_weight){
            // throw new LogicException('实际长宽高必须填写');
            // }
            //渠道无要求，且长宽高未填全，全部设置为null
            $actualLength = $actualWidth = $actualHeight = null;
        } else {
            if (!is_numeric($actualLength) || !is_numeric($actualWidth) || !is_numeric($actualHeight)) {
                throw new LogicException('实际长宽高必须都为数字，请检查输入');
            }

            [$actualLength, $actualWidth, $actualHeight] = Helper::fixAllDimensions((float)$actualLength, (float)$actualWidth, (float)$actualHeight, 'scan-order', $order);
            //实际长宽高都填写的情况下进行校正
            if (!\App\Helper::isDimensionsCorrect($actualLength, $actualWidth, $actualHeight)) {
                [$actualLength, $actualWidth, $actualHeight] = \App\Helper::dimensionsCorrect($actualLength, $actualWidth, $actualHeight);
            }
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
            return $this->response([], '客户要求包材', 422);
        } elseif ($materialId) {
            $material = PackingMaterial::find($materialId);
            if (!$order->isCorrectPackage($material)) {
                return $this->response([], "包材不匹配，客户要求：{$order->getPackageTypeName()} ，但选择了：{$material->name}($material->barcode)", 422);
            }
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

            // 扫描出库，无法计算运费运费的订单，抛出提示信息
            if (!isset($order->priceTable['sum'])) {
                throw new LogicException('订单无法计算价格');
            }

            // 保存扫码出库完成时间
            $order->scan_order_at  = \Carbon\Carbon::now();
            $order->dimension_unit = 'cm';
            $order->save();

            // 标记对应机器人作业已出库
            RobotOrderJobTask::orderOutbound($order->id, OutboundOrder::class);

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
        $order->dimension_unit = 'cm';

        $order->save();

        return $this->response($order);
    }


    /**
     * @whj-notice: 需要合并大宗的扣费
     */
    public function charge($id)
    {
        $order = OutboundOrder::find($id);

        try {
            $order->charge();
        } catch (ChargeException | UserStatementException | InventoryException | LogicException $e) {
            if ($order->canRunEvent('deduce_failed')) {
                $order->runEvent('deduce_failed');
            }
            throw new LogicException($e->getMessage() . '，订单已进入未扣费状态。');
        }
        $this->sendWeChatTpl($order);
        return $this->response([], '添加待扣费队列成功');
    }

    /**
     * @whj-notice: 需要合并大宗的 revert
     */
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
