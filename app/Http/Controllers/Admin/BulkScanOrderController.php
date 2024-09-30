<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\Exceptions\InventoryException;
use App\PackingMaterial;
use App\Services\Lock\SimpleRoughLock;
use App\Services\WeChatService;
use App\WxUser;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Exceptions\UserStatementException;
use App\Exceptions\LogicException;
use App\Exceptions\ChargeException;
use App\Models\RobotOrderJobTask;

class BulkScanOrderController extends BaseController
{
    public function search(Request $request)
    {
        // 扫描进来的Tracking
        $query1 = $request->input('query1');
        // 使用tracking规范自动调整的Tracking
        $query2 = $request->input('query2');
        $query3 = $request->input('query3', null);
        if (strlen($query1) < 1 || strlen($query2) < 1 || strlen($query3) < 1) {
            return $this->response([], 'tracking不能为空', 422);
        }
        //$query1长度大于34的时候$query3必填
        if (strlen($query1) >= 34 && strlen($query3) < 1) {
            return $this->response([], 'query3不能为空', 422);
        }

        $deliveryBoxes = BulkOutboundOrderDeliveryBox::query()
            ->where('created_at', '>', \now()->startOfDay()->addMonths(-6))
            ->where(function ($query) use ($query1, $query2, $query3) {
                $query->orWhere('tracking_no', $query1)
                    ->orWhere('tracking_no', $query2);
                if (strlen($query1) >= 34 && strlen($query3) >= 1) {
                     $query->orWhere('tracking_no', $query3);
                }
            })
            ->whereHas('delivery.order')
            ->get();
        if (!$deliveryBoxes) {
            return $this->response([], '未找到订单记录', 422);
        }

        $orderLists = [];
        foreach ($deliveryBoxes as $_dBox) {
            $_orderId = BulkOutboundOrder::deliveryOrderMap($_dBox->delivery_id);
            if (!isset($orderLists[$_orderId])) {
                $_orderQuery = BulkOutboundOrder::query()->where('id', $_orderId);
                $_orderQuery->setEagerLoads([]);
                $_order = $_orderQuery->first();
                if ($_order && in_array($_order->type, BulkOutboundOrder::typesForScan())) {
                    $orderLists[$_orderId] = $_order;
                }
            }
        }
        if (count($orderLists) > 1) {
            $msg = '根据tracking查找到了多条订单：';
            foreach ($orderLists as $_order) {
                $msg .= $_order->orderId . ', ';
            }
            $msg = rtrim($msg, ', ');
            return $this->response([], $msg, 422);
        }
        if (count($orderLists) < 1) {
            return $this->response([], '未找到可扫描类型的订单记录', 422);
        }
        $order = current($orderLists);

        if (!in_array($order->type, BulkOutboundOrder::typesForScan())) {
            return $this->response([], '订单类型不正确，该订单类型为：' . $order->type, 422);
        }
        if (!$order->isState(BulkOutboundOrder::STATE_WAITING_FOR_SHIP)) {
            $humanState = $order->state;
            return $this->response([], '订单状态不正确，该订单状态为：' . $humanState, 422);
        }

        //$order = BulkOutboundOrder::find($order->id); //读取一堆附加数据
        $data = $order->toArray();
        $newItems = [];
        $boxes = $order->boxes;
        if ($order->scanTypeButIgnore($boxes)) { //历史订单：如果一个订单有多个box，其中有tracking不相同的box。
            return $this->response([], '订单：' . $order->orderId . ' 里的箱子包含有两种以上的tracking，请到大宗订单列表中操作发货。', 422);
        }
        foreach ($boxes as $_box) {
            foreach ($_box->items as $item) {
                $exists = false;
                foreach ($newItems as $key => $newItem) {
                    // 存在一样的商品 需要合并
                    if ($newItem['commodity_id'] == $item->commodity_id) {
                        $newItems[$key]['count'] += $item->count;
                        $exists = true;
                        break;
                    }
                }
                if (!$exists) {
                    $_new = [
                        'commodity_id' => $item->commodity_id,
                        'count' => $item->count,
                        'commodity' => BulkCommodity::find($item->commodity_id)
                    ];

                    // 追溯合并前的 SKU
                    $_new['commodity']['old_barCode'] = null;
                    $_new['commodity']['old_SKU'] = null;
                    if (!empty($plan = $_new['commodity']->commodityPlan)) {
                        $_new['commodity']['old_barCode'] = $plan['from_barCode'];
                        $_new['commodity']['old_SKU'] = $plan['from_SKU'];
                        unset($plan, $_new['commodity']->commodityPlan);
                    }

                    $newItems[] = $_new;
                }
            }
        }
        $data['items'] = $newItems;

        return $this->response(['order' => $data]);
    }

    /**
     * @throws
     */
    public function charge($id)
    {
        $this->doCharge($id);

        return $this->response([], '添加待扣费队列成功');
    }

    public function batchCharge(Request $request)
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
            $order = BulkOutboundOrder::find($id);
            if (empty($order)) { //扫描页面可能提交两个数据源的订单，如果找不到，跳过
                $res['fail'] += 1;
                continue;
            }
            try {
                $this->doCharge($id);
                $res['success'] += 1;
            } catch (ChargeException | UserStatementException | LogicException  | InventoryException $e) {
                $res['fail'] += 1;
            }
        }

        return $this->response($res);
    }

    public function update($id, Request $request)
    {
        $order = BulkOutboundOrder::findOrFail($id);

        if (!$order) {
            throw new LogicException("Order not found.");
        }

        if (!in_array($order->type, BulkOutboundOrder::typesForScan())) {
            throw new LogicException('该订单类型不能通过扫描来发货。');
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

        return $this->response($order);
    }

    public function revert($id, Request $request)
    {
        $order = BulkOutboundOrder::find($id);
        if (!$order->canRunEvent('check_revert')) {
            throw new LogicException('订单不是未扣费状态');
        }

        $order->runEvent('check_revert');

        return $this->response();
    }

    public function doCharge($id)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING);

        $order = BulkOutboundOrder::findOrFail($id);
        if (!in_array($order->type, BulkOutboundOrder::typesForScan())) {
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
                $deliveries = $order->deliveries()->get();
                $product = '';
                $count = '';
                $storage = '';
                foreach ($deliveries as $delivery) {
                    foreach ($delivery->items()->get() as $item) {
                        $bulkCommodity = BulkCommodity::find($item->commodity_id);
                        $product .= $bulkCommodity->declareChineseName . ",";
                        $count .= $item->count . ",";
                        $storage .= $bulkCommodity->warehouseMountedCountRealTime($order->warehouse_id) . ",";
                    }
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
}
