<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Exceptions\LogicException;
use App\Http\Requests\SfExpress\CustomerLabelOrdersController\CustomerLabelOrdersCancelRequest;
use App\Http\Requests\SfExpress\CustomerLabelOrdersController\CustomerLabelOrdersCreateRequest;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\Models\SfExpress\SfTransferOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfCustomerLabelOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfTransferOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Throwable;

class CustomerLabelOrdersController extends SfExpressController
{
    /**
     * @desc 3.6 出库单下发接口
     * DOWNLOAD_SALE_ORDER_SERVICE
     *
     * @param  Request  $request
     *
     * @return array
     * @throws Throwable
     */
    public function orderCreateWithLabel(Request $request)
    {
        $requestData = $request->input('request');
        $routeName = Route::currentRouteName() ?? '';
        $validator = validator(
            $request->all(),
            (new CustomerLabelOrdersCreateRequest())->rules(),
            (new CustomerLabelOrdersCreateRequest())->messages()
        );

        if ($validator->fails()) {
            return self::validationErrorResponse($routeName, $validator);
        }
        // 校验服务名称
        $serviceName = $requestData['_attr']['service'] ?? 'UNKNOWN_SERVICE';
        $shouldServiceName = self::getServiceNameByRoute($routeName);
        if ($serviceName !== $shouldServiceName) {
            return SfTools::baseErrorResponseStructure($routeName, self::ERROR_SERVICE_MISMATCH);
        }

        $userId = (int)(Auth::id() ?? 0);

        $SaleOrders = $requestData['Body']['DownloadSaleOrderRequest']['SaleOrders']['SaleOrder'] ?? [];

        $accepted = 0;
        $rejected = 0;
        $itemResults = [];

        foreach ($SaleOrders as $saleOrder) {
            $transactionId = $saleOrder['TransactionId'] ?? '';
            // 这里开始分流 区分是创建三方上传订单还是批量中转非转运订单
            if (SfTools::isTransferOrder($saleOrder)) {
                // 创建批量中转非转运订单
                try {
                    DB::beginTransaction();
                    $service = SfService::getService(SfTransferOrder::class);
                    /** @var SfTransferOrderService $service */
                    $sfTransferOrder = $service->storeSfTransferOrder($saleOrder, $userId);
                    $sfTransferOrder->runEvent('accept');
                    DB::commit();
                    $accepted++;
                    $itemResults[] = [
                        'TransactionId' => $transactionId,
                        'Result'        => self::SUCCESS_CODE,
                        'Note'          => 'success'
                    ];
                } catch (Throwable $th) {
                    DB::rollBack();
                    // 特殊处理出库单重试问题 幂等情况下返回成功给顺丰
                    if ($th instanceof LogicException && $th->getCode() == SfExpressController::ERROR_ORDER_ALREADY_EXISTS['code']) {
                        $accepted++;
                        $itemResults[] = [
                            'TransactionId' => $transactionId,
                            'Result'        => self::SUCCESS_CODE,
                            'Note'          => 'success'
                        ];
                    } else {
                        $rejected++;
                        $itemResults[] = [
                            'TransactionId' => $transactionId,
                            'Result'        => self::ERROR_CODE,
                            'Note'          => $th->getMessage()
                        ];
                    }
                }
            } else {
                // 创建三方上传订单
                try {
                    DB::beginTransaction();
                    $service = SfService::getService(SfCustomerLabelOrder::class);
                    /** @var SfCustomerLabelOrderService $service */
                    $sfCustomerLabelOrder = $service->storeSfCustomerLabelOrder($saleOrder, $userId);
                    $sfCustomerLabelOrder->runEvent('accept');
                    DB::commit();
                    $accepted++;
                    $itemResults[] = [
                        'TransactionId' => $transactionId,
                        'Result'        => self::SUCCESS_CODE,
                        'Note'          => 'success'
                    ];
                } catch (Throwable $th) {
                    DB::rollBack();
                    // 特殊处理出库单重试问题 幂等情况下返回成功给顺丰
                    if ($th instanceof LogicException && $th->getCode() == SfExpressController::ERROR_ORDER_ALREADY_EXISTS['code']) {
                        $accepted++;
                        $itemResults[] = [
                            'TransactionId' => $transactionId,
                            'Result'        => self::SUCCESS_CODE,
                            'Note'          => 'success'
                        ];
                    } else {
                        $rejected++;
                        $itemResults[] = [
                            'TransactionId' => $transactionId,
                            'Result'        => self::ERROR_CODE,
                            'Note'          => $th->getMessage()
                        ];
                    }
                }
            }
        }

        $head = ($rejected > 0) ? 'PART' : 'OK';
        $message = sprintf('SKU success: %d fail: %d', $accepted, $rejected);

        return [
            'Response' => [
                '_attr' => ['service' => $serviceName],
                'Head'  => $head,
                'Body'  => [
                    'DownloadOrderResponse' => [
                        'AcceptedTransactions' => $accepted,
                        'RejectedTransactions' => $rejected,
                        'Message'              => $message,
                        'SaleOrders'           => [
                            'SaleOrder' => $itemResults
                        ]
                    ]
                ]
            ]
        ];
    }


    /**
     * @desc 3.8 出库取消下发接口
     * DOWNLOAD_BATCH_CANCEL_ORDER_SERVICE
     *
     * @param  Request  $request
     *
     * @return array
     * @throws Throwable
     */
    public function orderCancel(Request $request)
    {
        $requestData = $request->input('request');
        $routeName = Route::currentRouteName() ?? '';
        $validator = validator(
            $request->all(),
            (new CustomerLabelOrdersCancelRequest())->rules(),
            (new CustomerLabelOrdersCancelRequest())->messages()
        );

        if ($validator->fails()) {
            return self::validationErrorResponse($routeName, $validator);
        }
        // 校验服务名称
        $serviceName = $requestData['_attr']['service'] ?? 'UNKNOWN_SERVICE';
        $shouldServiceName = self::getServiceNameByRoute($routeName);
        if ($serviceName !== $shouldServiceName) {
            return SfTools::baseErrorResponseStructure($routeName, self::ERROR_SERVICE_MISMATCH);
        }

        $cancelSaleOrders = $requestData['Body']['DownloadBatchCancelOrderRequest']['Orders']['Order'] ?? [];

        $accepted = 0;
        $rejected = 0;
        $itemResults = [];

        foreach ($cancelSaleOrders as $cancelSaleOrder) {
            $orderCode = $cancelSaleOrder['OrderCode'] ?? '';
            $erpOrder = $cancelSaleOrder['ErpOrder'] ?? '';
            try {
                DB::beginTransaction();
                $this->cancel($cancelSaleOrder);
                DB::commit();
                $accepted++;
                $itemResults[] = [
                    'OrderCode' => $orderCode,
                    'ErpOrder'  => $erpOrder,
                    'Result'    => self::SUCCESS_CODE,
                    'Note'      => 'success'
                ];
            } catch (Throwable $th) {
                DB::rollBack();
                // 顺丰要求已经取消的订单直接返回成功
                if ($th instanceof LogicException && $th->getCode() == SfExpressController::ERROR_ORDER_ALREADY_CANCELLED['code']) {
                    $accepted++;
                    $itemResults[] = [
                        'OrderCode' => $orderCode,
                        'ErpOrder'  => $erpOrder,
                        'Result'    => self::SUCCESS_CODE,
                        'Note'      => 'success'
                    ];
                } else {
                    $rejected++;
                    $itemResults[] = [
                        'OrderCode' => $orderCode,
                        'ErpOrder'  => $erpOrder,
                        'Result'    => self::ERROR_CODE,
                        'Note'      => $th->getMessage()
                    ];
                }
            }
        }

        $head = ($rejected > 0) ? 'PART' : 'OK';

        return [
            'Response' => [
                '_attr' => [
                    'service' => SfExpressController::getServiceNameByRoute($routeName),
                    'lang'    => 'en_US'
                ],
                'Head'  => $head,
                'Body'  => [
                    'DownloadBatchCancelOrderResponse' => [
                        'AcceptedTransactions' => $accepted,
                        'RejectedTransactions' => $rejected,
                        'Orders'               => [
                            'Order' => $itemResults
                        ]
                    ]
                ]
            ]
        ];
    }


    /**
     * @desc 取消订单逻辑
     *
     * @param  array  $cancelSaleOrders
     *
     * @return void
     * @throws LogicException
     */
    private function cancel(array $cancelSaleOrders): void
    {
        $shipmentId = $cancelSaleOrders['OrderCode'] ?? '';

        // 查找关联的活动订单 (可能存在于两个不同的模型中，但根据业务规则，一个 $shipmentId 只会存在一种订单)
        $sfOrder = SfCustomerLabelOrder::where('shipment_id', $shipmentId)->first()
            ?? SfTransferOrder::where('shipment_id', $shipmentId)->first();

        if (is_null($sfOrder)) {
            // 如果没有活动订单，检查是否已经软删除了
            $isTrashed = SfCustomerLabelOrder::onlyTrashed()->where('shipment_id', $shipmentId)->exists()
                || SfTransferOrder::onlyTrashed()->where('shipment_id', $shipmentId)->exists();

            if ($isTrashed) {
                // 顺丰要求已经取消的订单直接返回成功
                return;
            }

            /** @psalm-suppress InvalidArgument */
            throw new LogicException(self::ERROR_ORDER_NOT_FOUND['message'], self::ERROR_ORDER_NOT_FOUND['code']);
        }

        // 检查订单及其出库单是否可以取消 这里会有一个范围问题
        // TODO 批量中转订单的可取消范围会不会更大 后续遇到以后再确认先这样
        if (!$sfOrder->outboundOrder->canDelete()) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(self::ERROR_ORDER_CANNOT_CANCEL['message'], self::ERROR_ORDER_CANNOT_CANCEL['code']);
        }

        // 执行取消逻辑
        if (is_null($sfOrder->delete_reason)) {
            $sfOrder->delete_reason = $sfOrder::DELETE_REASON_SF_OPERATION;
            $sfOrder->save();
        }
        // 删除顺丰出库单 & 至美通出库单
        $sfOrder->runEvent('cancel');
    }
}
