<?php

namespace App\Http\Controllers\Api\Temu;

use App\Exceptions\LogicException;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Services\Notify\TemuNotify;
use App\Services\Temu\Logic\OrderFeeLogic;
use App\Services\Temu\Tools\TemuTools;
use Illuminate\Http\Request;

class OutboundOrderFeeController extends TemuController
{
    /**
     * @desc   6.3 获取出库订单费用小包
     * bg.certified.warehouse.order.getOutboundOrderFee
     * @param Request $request
     * @return array
     */
    public function getOutboundOrderFee(Request $request): array
    {
        try {
            $batchOrderNo = $request->json('batchOrderNo');
            $userId = auth()->id();

            $temuQueryBatchOrder = TemuQueryBatchOrder::where('batch_order_no', $batchOrderNo)->where('user_id', $userId)->first();
            $temuQueryBulkBatchOrder = TemuQueryBulkBatchOrder::where('batch_order_no', $batchOrderNo)->where('user_id', $userId)->first();

            if (!$temuQueryBatchOrder && !$temuQueryBulkBatchOrder) {
                return [
                    'success' => false,
                    'errorCode' => self::OUTBOUND_ORDER_FEE_NOT_FOUND['code'],
                    'errorMsg' => self::OUTBOUND_ORDER_FEE_NOT_FOUND['msg'],
                    'result' => [],
                    'serverTime' => time()
                ];
            }
            $result = [];
            // 从批单查询子订单
            if ($temuQueryBatchOrder) {
                $result = OrderFeeLogic::getOutboundOrderFeeResult($temuQueryBatchOrder);
            }
            if ($temuQueryBulkBatchOrder) {
                $result = OrderFeeLogic::getBulkOutboundOrderFeeResult($temuQueryBulkBatchOrder);
            }

            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => $result,
                'serverTime' => time()
            ];
        } catch (\Exception $e) {
            TemuNotify::responseError(self::OUTBOUND_ORDER_FEE_ERROR['msg'] . ':' . $e->getMessage());
            return [
                'success' => false,
                'errorCode' => self::OUTBOUND_ORDER_FEE_ERROR['code'],
                'errorMsg' => self::OUTBOUND_ORDER_FEE_ERROR['msg'],
                'result' => [],
                'serverTime' => time()
            ];
        }
    }
}
