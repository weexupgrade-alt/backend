<?php

namespace App\Http\Controllers\Api\Temu;

use App\Http\Requests\Temu\OutboundOrderFeeController\GetOutboundOrderFeeRequest;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Logic\OrderFeeLogic;
use Throwable;

class OutboundOrderFeeController extends TemuController
{
    /**
     * @desc   6.3 获取出库订单费用小包
     * bg.certified.warehouse.order.getOutboundOrderFee
     * @param GetOutboundOrderFeeRequest $request
     * @return array
     */
    public function getOutboundOrderFee(GetOutboundOrderFeeRequest $request): array
    {
        try {
            $batchOrderNo = $request->json('batchOrderNo');
            $userId = auth()->id();

            $temuQueryBatchOrder = TemuQueryBatchOrder::where('batch_order_no', $batchOrderNo)->where('user_id', $userId)->first();
            $temuQueryBulkBatchOrder = TemuQueryCustomerLabelBatchOrder::where('batch_order_no', $batchOrderNo)->where('user_id', $userId)->first();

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
        } catch (Throwable $e) {
            TemuNotify::responseError(self::OUTBOUND_ORDER_FEE_ERROR['msg'] . ':' . $e->getMessage(), $e);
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
