<?php

namespace App\Http\Controllers\Api\Temu;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\OutboundOrder;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OrderCancelController extends TemuController
{
    //    55：订单取消接单成功（异步）
    //    60：订单取消成功
    //    70：订单取消失败
    //    99：订单异常（带原因）
    public const CANCEL_SUCCESS = 60;
    public const CANCEL_FAIL = 70;
    public const CANCEL_EXCEPTION = 99;

    /**
     * @desc 取消订单
     * 包含小包单和大宗单
     * @param  Request  $request
     * @return array
     */
    public function orderCancel(Request $request)
    {
        $cwCustomCode = $request->json('cwCustomCode');                           // 仓储系统客户编码
        $cwAppKey = $request->json('cwAppKey');                                   // 仓储系统appKey
        $cwAccessToken = $request->json('cwAccessToken');                         // 仓储系统accessToken
        $platform = $request->json('platform');                                   // 平台标识
        $batchOrderNo = $request->json('batchOrderNo');                           // 批次单号
        $cwProviderCode = $request->json('cwProviderCode');                       // 仓储系统提供商编码
        $cwProviderName = $request->json('cwProviderName');                       // 仓储系统提供商名称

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
        // 真实逻辑处理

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
        } catch (Exception $e) {
            DB::rollBack();
            // TODO: 软删除处理中的异常码,需要转换处理，返回的错误信息需要翻译？？ 返回的错误信息需要过滤？？
            return [
                'success' => false,
                'errorCode' => $e->getCode(),
                'errorMsg' => $e->getMessage(),
                'result' => [
                    'batchOrderNo' => $batchOrderNo,
                    'orderStatus' => 99
                ],
                'serverTime' => time()
            ];
        }
    }

    /**
     * @desc 取消订单
     * @param  mixed  $batchOrderNo
     * @return void
     * @throws LogicException
     */
    private function cancel(string $batchOrderNo): void
    {
        // 根据批次单号查询订单
        $temuQueryBatchOrder = TemuQueryBatchOrder::where('batch_order_no', $batchOrderNo)->first();
        $temuQueryBulkBatchOrder = TemuQueryBulkBatchOrder::where('batch_order_no', $batchOrderNo)->first();
        $userId = auth()->id();

        if (!$temuQueryBatchOrder && !$temuQueryBulkBatchOrder) {
            throw new LogicException('取消失败，批次单号不存在', self::CANCEL_FAIL);   // TODO:翻译原因
        }

        if ($temuQueryBatchOrder) {
            // 小包单
            $outboundOrderIds = $temuQueryBatchOrder->orderList()->pluck('outbound_order_id')->toArray();
            $orders = OutboundOrder::where('user_id', $userId)->canDeleted()->whereIn('id', $outboundOrderIds)->get();
            // 检查是否可以全部删除
            if ($orders->count() != count($outboundOrderIds)) {
                throw new LogicException('取消失败，部分订单状态不允许取消', self::CANCEL_EXCEPTION); // TODO:翻译原因
            }
            $temuQueryBatchOrder->orderList()->delete();
            $temuQueryBatchOrder->delete();
        }
        if ($temuQueryBulkBatchOrder) {
            // 大包单
            $outboundOrderIds = $temuQueryBulkBatchOrder->bulkOrderList()->pluck('bulk_outbound_order_id')->toArray();
            $orders = BulkOutboundOrder::where('user_id', $userId)->whereIn('id', $outboundOrderIds)->get();
            $canDeleteCount = $orders->sum(function (BulkOutboundOrder $order) {
                return $order->canDelete() ? 1 : 0;
            });
            // 检查是否可以全部删除
            if ($canDeleteCount != count($outboundOrderIds)) {
                throw new LogicException('取消失败，部分订单状态不允许取消', self::CANCEL_EXCEPTION); // TODO:翻译原因
            }
            $temuQueryBulkBatchOrder->bulkOrderList()->delete();
            $temuQueryBulkBatchOrder->delete();
        }

        if ($orders->isNotEmpty()) {
            foreach ($orders as $order) {
                $order->delete();
            }
        }
    }
}
