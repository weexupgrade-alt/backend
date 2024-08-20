<?php

namespace App\Http\Controllers\Api\Temu;

use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Services\Temu\Abstract\TemuService;
use App\Services\Temu\Business\TemuQueryBulkBatchOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BulkOrdersController extends TemuController
{
    public function orderCreateWithLabel(Request $request)
    {
        $preData = $request->all();
        $preData['user_id'] = auth()->id();

        // 重复下单检测是否已经创建过订单 如果创建过则返回订单号 保证幂等性
        $bulkBatchOrder = TemuQueryBulkBatchOrder::where('batch_order_no', $preData['batchOrderNo'])->first();
        if ($bulkBatchOrder) {
            return [
                'success' => true,
                'errorMsg' => '',
                'errorCode' => 0,
                'result' => [
                    'batchOrderNo' => $bulkBatchOrder->batch_order_no,
                    'orderStatus' => $bulkBatchOrder->status
                ],
                'serverTime' => time()
            ];
        }

        // 业务逻辑
        $orderList = collect($preData['orderList'])->groupBy('orderSn')->toArray();
        // 整理数据结构一致
        $preData['splitOrderList'] = $this->arrangeOrderList($orderList);

        try {
            DB::beginTransaction();
            /** @var TemuQueryBulkBatchOrderService $service */
            $service = TemuService::getService(TemuQueryBulkBatchOrder::class);
            $bulkBatchOrder = $service->store($preData);
            $bulkBatchOrder->runEvent('accept');
            DB::commit();
            return [
                'errorCode' => 0,
                'result' => [
                    'batchOrderNo' => $bulkBatchOrder->batch_order_no,
                    'orderStatus' => $bulkBatchOrder->status
                ],
                'serverTime' => time(),
                'success' => true
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            $message = $e->getMessage();
            if ($e instanceof ValidationException) {
                $message = join(',', $e->validator->errors()->all());
            }
            return [
                'errorCode' => 99,
                'errorMsg' => $message,
                'serverTime' => time(),
                'success' => false,
                'result' => [
                    'batchOrderNo' => $preData['batchOrderNo'],
                    'orderStatus' => 99
                ]
            ];
        }
    }
}
