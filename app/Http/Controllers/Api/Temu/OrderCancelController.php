<?php

namespace App\Http\Controllers\Api\Temu;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Http\Requests\Temu\OrderCancelController\OrderCancelRequest;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\OutboundOrder;
use Exception;
use Illuminate\Support\Facades\DB;
use Throwable;

class OrderCancelController extends TemuController
{
    //    55：订单取消接单成功（异步）
    //    60：订单取消成功
    //    70：订单取消失败
    public const CANCEL_SUCCESS = 60;
    public const CANCEL_FAIL = 70;

    /**
     * @desc 4.2 合作仓订单取消操作接口
     * 包含小包单和大宗单
     *
     * @param  OrderCancelRequest  $request
     *
     * @return array
     * @throws Throwable
     */
    public function orderCancel(OrderCancelRequest $request)
    {
        $batchOrderNo = $request->json('batchOrderNo');                           // 批次单号
        // 幂等性校验
        $temuQueryBatchOrder = TemuQueryBatchOrder::onlyTrashed()->where('batch_order_no', $batchOrderNo)->exists();
        $temuQueryBulkBatchOrder = TemuQueryBulkBatchOrder::onlyTrashed()->where('batch_order_no', $batchOrderNo)->exists();

        if ($temuQueryBatchOrder || $temuQueryBulkBatchOrder) {
            return [
                'success' => true,
                'result' => [
                    'batchOrderNo' => $batchOrderNo,
                    'orderStatus' => self::CANCEL_SUCCESS
                ],
                'serverTime' => time()
            ];
        }

        // 逻辑处理
        try {
            DB::beginTransaction();
            $this->cancel($batchOrderNo);
            DB::commit();
            return [
                'success' => true,
                'result' => [
                    'batchOrderNo' => $batchOrderNo,
                    'orderStatus' => self::CANCEL_SUCCESS
                ],
                'serverTime' => time()
            ];
        } catch (Throwable $e) {
            DB::rollBack();
            return [
                'success' => false,
                'errorCode' => $e->getCode(),
                'errorMsg' => $e->getMessage(),
                'result' => [
                    'batchOrderNo' => $batchOrderNo,
                    'orderStatus' => self::CANCEL_FAIL
                ],
                'serverTime' => time()
            ];
        }
    }

    /**
     * @desc 取消订单逻辑
     * @param  string  $batchOrderNo
     * @return void
     * @throws LogicException
     */
    private function cancel(string $batchOrderNo): void
    {
//        $orders = collect();
        // 根据批次单号查询订单
        $temuQueryBatchOrder = TemuQueryBatchOrder::where('batch_order_no', $batchOrderNo)->first();
        $temuQueryBulkBatchOrder = TemuQueryBulkBatchOrder::where('batch_order_no', $batchOrderNo)->first();
        $userId = auth()->id();

        if (!$temuQueryBatchOrder && !$temuQueryBulkBatchOrder) {
            throw new LogicException('Order cancel failed. Please double check your order number or status.', self::CANCEL_FAIL);
        }

        if ($temuQueryBatchOrder) {
            // 小包单
            $outboundOrderIds = $temuQueryBatchOrder->orderList()->pluck('outbound_order_id')->toArray();
            $orders = OutboundOrder::where('user_id', $userId)
                ->where('order_type', OutboundOrder::TYPE_OUTBOUND_ORDER) // 只查询小包单
                ->canDeleted()->whereIn('id', $outboundOrderIds)->get();
            // 检查是否可以全部删除
            if ($orders->count() != count($outboundOrderIds)) {
                throw new LogicException('Order cancel failed. Please double check your order number or status.', self::CANCEL_FAIL);
            }
            $temuQueryBatchOrder->setDeleteReason(TemuQueryBatchOrderList::DELETE_REASON_TEMU_OPERATION);
            $temuQueryBatchOrder->runEvent('cancel');
        }
        if ($temuQueryBulkBatchOrder) {
            // 大宗单
            $outboundOrderIds = $temuQueryBulkBatchOrder->bulkOrderList()->pluck('bulk_outbound_order_id')->toArray();
            $orders = BulkOutboundOrder::where('user_id', $userId)->whereIn('id', $outboundOrderIds)->get();
            $canDeleteCount = $orders->sum(function (BulkOutboundOrder $order) {
                return $order->canDelete() ? 1 : 0;
            });
            // 检查是否可以全部删除
            if ($canDeleteCount != count($outboundOrderIds)) {
                throw new LogicException('Order cancel failed. Please double check your order number or status.', self::CANCEL_FAIL);
            }
            $temuQueryBulkBatchOrder->setDeleteReason(TemuQueryBulkBatchOrderList::DELETE_REASON_TEMU_OPERATION);
            $temuQueryBulkBatchOrder->runEvent('cancel');
        }
    }
}
