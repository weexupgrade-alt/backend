<?php

namespace App\Http\Controllers\Api\Temu;

use App\Exceptions\LogicException;
use App\Http\Requests\Temu\CustomerLabelOrdersController\OrderCreateWithLabelRequest;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract\TemuService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuQueryCustomerLabelBatchOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class CustomerLabelOrdersController extends TemuController
{
    /**
     * @desc 4.5 履约订单带平台面单接口
     * bg.certified.warehouse.order.createWithLabel
     *
     * @param  OrderCreateWithLabelRequest  $request
     *
     * @return array
     * @throws Throwable
     */
    public function orderCreateWithLabel(OrderCreateWithLabelRequest $request)
    {
        $preData = $request->all();
        $preData['user_id'] = auth()->id();

        // 重复下单检测是否已经创建过订单 如果创建过则返回订单号 保证幂等性
        $bulkBatchOrder = TemuQueryCustomerLabelBatchOrder::where('batch_order_no', $preData['batchOrderNo'])->first();
        if ($bulkBatchOrder) {
            return [
                'success' => true,
                'errorMsg' => '',
                'errorCode' => 0,
                'result' => [
                    'batchOrderNo' => $bulkBatchOrder->batch_order_no,
                    'orderStatus' => 10  // TEMU可能会因为超时重试，这时候若返回其他订单状态TEMU认为请求不成功，只能返回 10
                ],
                'serverTime' => time()
            ];
        }
        // 检查相同订单号是不是已经被取消过
        $canceledBulkBatchOrder = TemuQueryCustomerLabelBatchOrder::onlyTrashed()->where('batch_order_no', $preData['batchOrderNo'])->first();
        if ($canceledBulkBatchOrder) {
            return [
                'success' => false,
                'errorCode' => self::ORDER_ALREADY_CANCELED['code'],
                'errorMsg' => self::ORDER_ALREADY_CANCELED['msg'],
                'result' => [
                    'batchOrderNo' => $preData['batchOrderNo'],
                    'orderStatus' => 99
                ],
                'serverTime' => time()
            ];
        }
        // 检查仓库是否支持
        if (!TemuTools::checkSupportWarehouseCode($preData['cwWarehouseCode'])) {
            return [
                'success' => false,
                'errorCode' => self::UN_SUPPORT_WAREHOUSES['code'],
                'errorMsg' => self::UN_SUPPORT_WAREHOUSES['msg'],
                'result' => [
                    'batchOrderNo' => $preData['batchOrderNo'],
                    'orderStatus' => 99
                ],
                'serverTime' => time()
            ];
        }
        // 检查物流渠道是否支持
        if (!TemuTools::checkBulkSupportLogisticsProduct($preData['cwWarehouseCode'], $preData['carrierService'])) {
            return [
                'success' => false,
                'errorCode' => self::UN_SUPPORT_SHIPPING_CHANNEL['code'],
                'errorMsg' => self::UN_SUPPORT_SHIPPING_CHANNEL['msg'],
                'result' => [
                    'batchOrderNo' => $preData['batchOrderNo'],
                    'orderStatus' => 99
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
            /** @var TemuQueryCustomerLabelBatchOrderService $service */
            $service = TemuService::getService(TemuQueryCustomerLabelBatchOrder::class);
            $bulkBatchOrder = $service->store($preData);
            $bulkBatchOrder->runEvent('accept');
            DB::commit();
            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'batchOrderNo' => $bulkBatchOrder->batch_order_no,
                    'orderStatus' => $bulkBatchOrder->status
                ],
                'serverTime' => time()
            ];
        } catch (Throwable $e) {
            DB::rollBack();
            // 获取异常传递的错误码，有些特殊的异常，需要进行额外的处理
            $errCode = $e->getCode();

            $temuError = [
                'code' => self::BULK_ORDER_CREATE_ERROR['code'],
                'msg' => self::BULK_ORDER_CREATE_ERROR['msg'],
            ];
            $message = $e->getMessage();
            if ($e instanceof ValidationException) {
                $message = join(',', $e->validator->errors()->all());
            }
            if ($e instanceof LogicException) {
                if ($errCode == self::TEMU_COMMODITY_EMPTY_EXCEPTION_CODE) {
                    $temuError['code'] = self::BULK_ORDER_CREATE_ERROR_FOR_COMMODITY_EMPTY['code'];
                    $temuError['msg'] = self::BULK_ORDER_CREATE_ERROR_FOR_COMMODITY_EMPTY['msg'];
                }
            }
            // 飞书通知
            TemuNotify::responseError(self::BULK_ORDER_CREATE_ERROR['msg'] . ':' . $message, $e);
            return [
                'success' => false,
                'errorCode' => $temuError['code'],
                'errorMsg' => $temuError['msg'],
                'result' => [
                    'batchOrderNo' => $preData['batchOrderNo'],
                    'orderStatus' => 99
                ],
                'serverTime' => time()
            ];
        }
    }
}
