<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\ChargeException;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\Http\Requests\Admin\ScanOrderController\ApplyPackingMaterialRequest;
use App\Http\Requests\Admin\ScanOrderController\BatchChargeRequest;
use App\Http\Requests\Admin\ScanOrderController\ChargeRequest;
use App\Http\Requests\Admin\ScanOrderController\RevertRequest;
use App\Http\Requests\Admin\ScanOrderController\UnchargedOrdersRequest;
use App\Http\Requests\Admin\ScanOrderController\UpdateRequest;
use App\Http\Requests\Admin\ScanOrderController\TransformRequest;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotOrderJobTask;
use App\OutboundOrder;
use App\PackingMaterial;
use App\Services\DataType\Scopes\OutboundOrderTypeScope;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\WeChatService;
use App\ShippingChannel;
use App\WxUser;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    public function batchCharge(BatchChargeRequest $request)
    {
        $ids = $request->json('ids');

        if (!$ids or !is_array($ids)) {
            throw new LogicException('ids 参数格式不正确');
        }

        $res = [
            'success' => 0,
            'fail' => 0
        ];

        foreach ($ids as $id) {
            $order = OutboundOrder::query()->find($id);

            if (empty($order)) { //扫描页面可能提交两个数据源的订单，如果找不到，跳过
                $res['fail'] += 1;
                continue;
            }

            if ($order->isBulkOrder()) {
                $order = BulkOutboundOrder::query()->find($id);
                try {
                    $this->bulkDoCharge($order);
                    $res['success'] += 1;
                } catch (ChargeException | UserStatementException | LogicException  | InventoryException $e) {
                    $res['fail'] += 1;
                }
            } else {
                $order = OutboundOrder::query()->find($id);
                try {
                    $order->charge();
                    $res['success'] += 1;
                    // 暂时不处理微信发送模板消息的问题 https://github.com/zipto/backend-app/issues/556
                    // $this->sendWeChatTpl($order);
                } catch (ChargeException | UserStatementException | LogicException  | InventoryException $e) {
                    $res['fail'] += 1;
                    Helper::WriteLog('batch_charge', "OutbountOrderId:{$order->id},{$e->getMessage()}");
                    continue;
                }
            }
        }

        return $this->response($res);
    }


    public function update($id, UpdateRequest $request)
    {
        // 不分类型查询出库单
        $order = $this->getOneOrder($id);

        // 大宗出库单
        if (BulkOutboundOrder::class == get_class($order)) {
            if (!in_array($order->order_type, BulkOutboundOrder::typesForScan())) {
                throw new LogicException('该订单类型不能通过扫描来发货。');
            }

            Helper::WriteLog('debug', "Bulk: finish order after scan:" . $order->id);

            // 校验和填写包材
            $materialId = $request->input('material_id', "");
            if (!$materialId && $order->package_type) {
                throw new LogicException('客户要求包材');
            } elseif ($materialId) {
                /** @var PackingMaterial $material */
                $material = PackingMaterial::find($materialId);
                if (!$order->isCorrectPackage($material)) {
                    throw new LogicException("包材不匹配，客户要求：{$order->getPackageTypeName()} ，但选择了：{$material->name}($material->barcode)");
                }
                $order->package_id = $materialId;
                $order->save();
            }

            DB::transaction(function () use (&$order) {
                $order->scan_order_at  = \Carbon\Carbon::now();
                $order->save();
                // 标记对应机器人作业已出库
                RobotOrderJobTask::orderOutbound($order->id, BulkOutboundOrder::class);

                // 标记混合拣货作业已出库
                HybridPickingOrderJobTask::orderOutbound($order->id, BulkOutboundOrder::class);

                if ($order->canRunEvent('check_finish')) {
                    $order->runEvent('check_finish');
                }
            });
        } else {
            /** @var OutboundOrder $order */
            $order = $order;

            //检查商品重量是否匹配渠道要求
            $actualWeight = $request->json('actual_weight');

            // ZIPTO_USPS渠道 客户传的重量与实际重量 取大的重量为扫描重量
            // 因为出口易以客户传的重量扣费
            // 去掉渠道显性判断 ZIPTO_USPS 1. 是否取最大重量为扫描重量
            /** @var ShippingChannel $shippingChannel */
            $shippingChannel = $order->getShippingChannel();
            if ($shippingChannel) { /** @phpstan-ignore-line */
                $actualWeight = $shippingChannel->calcActualWeight($order, $actualWeight);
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

            $shippingChannelTransform = null;
            $shippingChannelTransform = $order->shippingChannelTransform([
                'weight' => $actualWeight,
                'length' => $actualLength,
                'width' => $actualWidth,
                'height' => $actualHeight,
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

            \DB::transaction(function () use (&$order, $material, $actualWeight, $actualLength, $actualWidth, $actualHeight, $shippingChannelTransform) {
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

                if ($shippingChannelTransform) {
                    $order->shipping_channel_key = $shippingChannelTransform['charge_shipping_channel'];
                    $meta = ['shipping_channel_transform' => $shippingChannelTransform];
                    $order->meta = $order->meta ? array_merge($order->meta, $meta) : $meta;
                }
                // 保存扫码出库完成时间
                $order->scan_order_at  = \Carbon\Carbon::now();
                $order->dimension_unit = 'cm';
                $order->save();

                // 标记对应机器人作业已出库
                RobotOrderJobTask::orderOutbound($order->id, OutboundOrder::class);

                // 标记混合拣货作业已出库
                HybridPickingOrderJobTask::orderOutbound($order->id, OutboundOrder::class);

                // 恢复已删除的订单
                if (!is_null($order->deleted_at)) {
                    $order->restore();
                }

                if ($order->canRunEvent('check_finish')) {
                    $order->runEvent('check_finish');
                }
            });
        }

        // 除了批量中转订单，其他订单 tracking_no 都在订单层
        $order->tracking_no = $order->isTransfer() && $order->boxes->isNotEmpty() ? $order->boxes->first()->tracking_no : $order->tracking_no;

        return $this->response([
            'data' => $order
        ]);
    }

    /**
     * @param $id
     * @param Request $request
     * @return JsonResponse
     * @throws LogicException
     * 用于几何扫描出库页的提交接口
     * 1. 传统扫描出库需要验证实重，几何扫描出库不需要验证实重
     * 2. 传统扫描出库需要更新机器人标识，几何扫描出库不需要更新机器人标识
     * 3. 传统扫描出库由已分拣改变状态为已出库，几何扫描出库由已分拣改变状态为待测量
     */
    public function updateGeometryScan($id, Request $request)
    {
        // 不分类型查询出库单
        $order = $this->getOneOrder($id);

        // 大宗出库单
        if (BulkOutboundOrder::class == get_class($order)) {
            if (!in_array($order->order_type, BulkOutboundOrder::typesForScan())) {
                throw new LogicException('该订单类型不能通过扫描来发货。');
            }

            Helper::WriteLog('debug', "Bulk: finish order after scan:" . $order->id);

            // 校验和填写包材
            $materialId = $request->input('material_id', "");
            if (!$materialId && $order->package_type) {
                throw new LogicException('客户要求包材');
            } elseif ($materialId) {
                /** @var PackingMaterial $material */
                $material = PackingMaterial::find($materialId);
                if (!$order->isCorrectPackage($material)) {
                    throw new LogicException("包材不匹配，客户要求：{$order->getPackageTypeName()} ，但选择了：{$material->name}($material->barcode)");
                }
                $order->package_id = $materialId;
                $order->save();
            }

            DB::transaction(function () use (&$order) {
                $order->scan_order_at  = \Carbon\Carbon::now();
                $order->save();

               // 几何扫码出库
                if ($order->canRunEvent('scan_finish')) {
                    $order->runEvent('scan_finish');
                }
            });
        } else {
            /** @var OutboundOrder $order */
            $order = $order;
            $order->validateOrderItems();

            $material = null;
            $materialId = $request->json('material_id', "");

            if (!$materialId && $order->is_package) {
                return $this->response([], '客户要求包材', 422);
            } elseif ($materialId) {
                $material = PackingMaterial::find($materialId);
                if (!$order->isCorrectPackage($material)) {
                    return $this->response(
                        [],
                        "包材不匹配，客户要求：{$order->getPackageTypeName()} ，但选择了：{$material->name}($material->barcode)",
                        422
                    );
                }
            }
            DB::transaction(function () use (
                &$order,
                $material,
            ) {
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

                // 扫描出库，无法计算运费运费的订单，抛出提示信息
                if (!isset($order->priceTable['sum'])) {
                    throw new LogicException('订单无法计算价格');
                }

                // 保存扫码出库完成时间
                $order->scan_order_at  = \Carbon\Carbon::now();
                $order->dimension_unit = 'cm';
                $order->save();

                // 恢复已删除的订单
                if (!is_null($order->deleted_at)) {
                    $order->restore();
                }

                // 几何扫码出库->待测量
                if ($order->canRunEvent('scan_finish')) {
                    $order->runEvent('scan_finish');
                }
            });
        }

        $order->tracking_no = $order->isTransfer() && $order->boxes->isNotEmpty() ? $order->boxes->first()->tracking_no : $order->tracking_no;


        return $this->response([
            'data' => $order
        ]);
    }

    public function applyPackingMaterial($id, ApplyPackingMaterialRequest $request)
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


    public function charge($id, ChargeRequest $request)
    {
        $order = $this->getOneOrder($id);

        // 大宗出库单
        if (BulkOutboundOrder::class == get_class($order)) {
            $this->bulkDoCharge($order);
        } else {
            // 小包出库单
            try {
                $order->charge();
            } catch (ChargeException | UserStatementException | InventoryException | LogicException $e) {
                if ($order->canRunEvent('deduce_failed')) {
                    $order->runEvent('deduce_failed');
                }
                throw new LogicException($e->getMessage() . '，订单已进入未扣费状态。');
            }
            $this->sendWeChatTpl($order);
        }

        return $this->response([], '添加待扣费队列成功');
    }

    public function revert($id, RevertRequest $request)
    {
        // 不分类型查询出库单
        $order = $this->getOneOrder($id);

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

    /**
     * 按实际订单类型返回一个订单
    */
    private function getOneOrder($id)
    {
        $order = OutboundOrder::query()
            ->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->find($id);

        if (!$order) {
            throw new LogicException("Order not found.");
        }

        if (in_array($order->order_type, BulkOutboundOrder::supportOrderTypes())) {
            $order = BulkOutboundOrder::query()->find($id);
        } else {
            $order = OutboundOrder::query()->find($id);
        }

        return $order;
    }

    public function bulkDoCharge($order)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        if (!in_array($order->order_type, BulkOutboundOrder::typesForScan())) {
            throw new LogicException('该订单类型不能通过扫描来发货。');
        }

        try {
            $order->charge();
        } catch (LogicException $e) {
            throw new LogicException($e->getMessage());
        } catch (UserStatementException | \Exception $e) {
            //余额不足 进入未扣费状态
            if ($order->canRunEvent('deduce_failed')) {
                $order->runEvent('deduce_failed');
            }

            throw new UserStatementException($e->getMessage());
        }

        try {
            $wxUser = WxUser::where('user_id', $order->user_id)->first();

            if ($wxUser) {
                $wechatService = new WeChatService();
                //查找订单商品 出库数量 及库存数
                $product = '';
                $count = '';
                $storage = '';
                foreach ($order->items()->get() as $item) {
                    $commodity = Commodity::find($item->commodity_id);
                    $product .= $commodity->declareChineseName . ",";
                    $count .= $item->count . ",";
                    $storage .= $commodity->warehouseMountedCountRealTime($order->warehouse_id) . ",";
                }

                $params = [
                    "first" => ["value" => '你的商品已出库成功。'],
                    "keyword1" => ["value" => Carbon::now()->toDateTimeString()],
                    "keyword2" => ["value" => $order->user->username],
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

        /**
     * 一件代发扫描出库时进行渠道转换
     * @param TransformRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function shippingChannelTransform(TransformRequest $request)
    {
        try {
            $id = $request->input('id');
            /** @var OutboundOrder $order */
            $order = OutboundOrder::query()->find($id);

            if (!$order) { /** @phpstan-ignore-line */
                throw new LogicException('订单不存在');
            }

            if ($order->order_type != OutboundOrder::TYPE_OUTBOUND_ORDER) {
                throw new LogicException('仅一件代发订单支持渠道转换');
            }

            $scanParams = [
                'weight' => $request->input('actual_weight'),
                'length' => $request->input('actual_length'),
                'width' => $request->input('actual_width'),
                'height' => $request->input('actual_height'),
            ];
            $result =  $order->shippingChannelTransform($scanParams);
            // 记录转换结果
            \App\Helper::writeLog('shipping_channel_transform', json_encode(
                [
                    'request' => $request->all(),
                    'result' => $result
                ]
            ));
        } catch (LogicException $e) {
            // 记录逻辑异常
            \App\Helper::writeLog('shipping_channel_transform', json_encode(
                [
                    'request' => $request->all(),
                    'logic_exception' => $e->getMessage()
                ]
            ));
            throw new LogicException($e->getMessage());
        } catch (\Exception $e) {
            // 记录其它异常
            \App\Helper::writeLog('shipping_channel_transform', json_encode(
                [
                    'request' => $request->all(),
                    'exception' => $e->getMessage()
                ]
            ));
            throw new LogicException($e->getMessage());
        }

        return $this->response($result);
    }
}
