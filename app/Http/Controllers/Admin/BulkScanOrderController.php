<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\Exceptions\InventoryException;
use App\Services\Lock\SimpleRoughLock;
use App\Services\WeChatService;
use App\WxUser;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Exceptions\UserStatementException;
use App\Exceptions\LogicException;
use App\Exceptions\ChargeException;

class BulkScanOrderController extends BaseController
{
    public function search(Request $request)
    {
        // 扫描进来的Tracking
        $query1 = $request->input('query1');
        // 使用tracking规范自动调整的Tracking
        $query2 = $request->input('query2');

        $deliveryBoxes = BulkOutboundOrderDeliveryBox::query()
            //->with('items.commodity')
            ->orWhere('tracking_no', $query1)
            ->orWhere('tracking_no', $query2)
            ->get();

        if (!$deliveryBoxes) {
            return $this->response([], '未找到订单记录', 404);
        }

        $orderLists = [];
        foreach ($deliveryBoxes as $_dBox) {
            $_order = $_dBox->delivery->order;
            if ($_order) $orderLists[$_order->id] = $_order;
        }
        if (count($orderLists) > 1) {
            return $this->response([], '该tracking关联的订单记录超过了1条。', 404);
        }
        if (count($orderLists) < 1) {
            return $this->response([], '未找到订单记录', 404);
        }
        $order = current($orderLists);

        if (!in_array($order->type, BulkOutboundOrder::typesForScan())) {
            return $this->response([], '订单类型不正确，该订单类型为：' . $order->type, 422);
        }
        if (!$order->isState(BulkOutboundOrder::STATE_WAITING_FOR_SHIP)) {
            $humanState = $order->state;
            return $this->response([], '订单状态不正确，该订单状态为：' . $humanState, 422);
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

        return $this->response($data);
    }

    /**
     * @throws
     */
    public function charge($id)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING);

        $order = BulkOutboundOrder::findOrFail($id);
        if (!in_array($order->type, BulkOutboundOrder::typesForScan())) {
            throw new LogicException('该订单类型不能通过扫描来发货。');
        }

        try {
            Helper::WriteLog('debug', "Bulk: go charge after scan:" . $order->id);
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

        $message = '添加待扣费队列成功';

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
                        $storage .= $bulkCommodity->storageCountByWarehouseId($order->warehouse_id) . ",";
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

        return $this->response([], $message);
    }
}
