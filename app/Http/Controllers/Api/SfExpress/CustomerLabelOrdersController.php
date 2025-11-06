<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Exceptions\LogicException;
use App\Http\Requests\SfExpress\CustomerLabelOrdersController\CustomerLabelOrdersCancelRequest;
use App\Http\Requests\SfExpress\CustomerLabelOrdersController\CustomerLabelOrdersCreateRequest;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfCustomerLabelOrderService;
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
        // 检查下订单是否已经被取消
        $shipmentId = $cancelSaleOrders['OrderCode'] ?? '';
        $existingOrder = SfCustomerLabelOrder::onlyTrashed()->where('shipment_id', $shipmentId)->first();
        if ($existingOrder) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(self::ERROR_ORDER_ALREADY_CANCELLED['message'], self::ERROR_ORDER_ALREADY_CANCELLED['code']);
        }

        // 订单不存在
        $sfCustomerLabelOrder = SfCustomerLabelOrder::where('shipment_id', $shipmentId)->first();
        if (!$sfCustomerLabelOrder) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(self::ERROR_ORDER_NOT_FOUND['message'], self::ERROR_ORDER_NOT_FOUND['code']);
        }

        // 检查订单是否可以取消
        $canDeleteOrder = $sfCustomerLabelOrder->outboundOrder->canDelete();
        if (!$canDeleteOrder) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(self::ERROR_ORDER_CANNOT_CANCEL['message'], self::ERROR_ORDER_CANNOT_CANCEL['code']);
        }

        if (is_null($sfCustomerLabelOrder->delete_reason)) {
            $sfCustomerLabelOrder->delete_reason = SfCustomerLabelOrder::DELETE_REASON_SF_OPERATION;
            $sfCustomerLabelOrder->save();
        }
        // 删除顺丰出库单 & 至美通出库单
        $sfCustomerLabelOrder->runEvent('cancel');
    }
}
