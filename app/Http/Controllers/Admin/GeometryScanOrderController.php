<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\ChargeException;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\Http\Requests\Admin\ScanOrderController\UnchargedOrdersRequest;
use App\Models\RobotOrderJobTask;
use App\OutboundOrder;
use App\PackingMaterial;
use App\Services\DataType\Scopes\OutboundOrderTypeScope;
use App\Services\Lock\SimpleRoughLock;
use App\Services\WeChatService;
use App\ShippingOrder;
use App\WxUser;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GeometryScanOrderController extends BaseController
{
    public function update($id, Request $request)
    {
        // 不分类型查询出库单
        $order = $this->getOneOrder($id);

        // 大宗出库单
        if (BulkOutboundOrder::class == get_class($order)) {
            if (!in_array($order->order_type, BulkOutboundOrder::typesForScan())) {
                throw new LogicException('该订单类型不能通过扫描来发货。1');
            }

            Helper::WriteLog('debug', "Bulk: finish order after scan:" . $order->id);

            // 校验和填写包材
            $materialId = $request->input('material_id', "");
            $box = $order->deliveries->first()->boxes->first();
            if (!$materialId && $box->package_type) {
                throw new LogicException('客户要求包材');
            } elseif ($materialId) {
                /** @var PackingMaterial $material */
                $material = PackingMaterial::find($materialId);
                if (!$box->isCorrectPackage($material)) {
                    throw new LogicException("包材不匹配，客户要求：{$box->getPackageTypeName()} ，但选择了：{$material->name}($material->barcode)");
                }
                $box->packing_material_id = $materialId;
                $box->save();
            }

            \DB::transaction(function () use (&$order) {
                $order->scan_order_at  = \Carbon\Carbon::now();
                $order->save();
                // 标记对应机器人作业已出库
                RobotOrderJobTask::orderOutbound($order->id, BulkOutboundOrder::class);

                if ($order->canRunEvent('check_finish')) {
                    $order->runEvent('check_finish');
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
                    return $this->response([], "包材不匹配，客户要求：{$order->getPackageTypeName()} ，但选择了：{$material->name}($material->barcode)", 422);
                }
            }

            \DB::transaction(function () use (&$order, $material) {
                if ($material) {
                    $order->packing_charge = $material->charge;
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
                if ($order->state_table) {
                    $order->state_table = array_merge($order->state_table, [ShippingOrder::SCAN_OUTBOUND_AT => Carbon::now()->toDateTimeString()]);
                } else {
                    $order->state_table = [ShippingOrder::SCAN_OUTBOUND_AT => Carbon::now()->toDateTimeString()];
                }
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
        }

        if ($order->isBulkOrder()) {
            $order->shipping_channel_key = $order->deliveries->isNotEmpty() ? $order->deliveries->first()->shipping_channel_key : '';
            $order->tracking_no = $order->deliveries->isNotEmpty() ? $order->deliveries->first()->boxes->first()->tracking_no : '';
        }

        return $this->response([
            'data' => $order
        ]);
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
}
