<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Exceptions\LogicException;
use App\Http\Requests\SfExpress\InboundOrdersController\InboundOrdersCancelRequest;
use App\Http\Requests\SfExpress\InboundOrdersController\InboundOrdersStoreRequest;
use App\Models\SfExpress\SfInboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfInboundOrdersService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Throwable;

class InboundOrdersController extends SfExpressController
{
    /**
     * @desc 入库域 - 入库单下发接口
     *
     * 3.4 入库单下发接口 DOWNLOAD_PURCHASE_ORDER_SERVICE
     *
     * @param  Request  $request
     *
     * @return array
     * @throws Throwable
     */
    public function store(Request $request): array
    {
        $routeName = Route::currentRouteName() ?? '';
        $validator = validator(
            $request->all(),
            (new InboundOrdersStoreRequest())->rules(),
            (new InboundOrdersStoreRequest())->messages()
        );

        if ($validator->fails()) {
            return self::validationErrorResponse($routeName, $validator);
        }

        $requestData = $request->input('request');
        // 校验服务名称
        $serviceName = $requestData['_attr']['service'] ?? 'UNKNOWN_SERVICE';
        $shouldServiceName = self::getServiceNameByRoute($routeName);
        if ($serviceName !== $shouldServiceName) {
            return SfTools::baseErrorResponseStructure($routeName, self::ERROR_SERVICE_MISMATCH);
        }

        $userId = (int)(Auth::id() ?? 0);
        $purchases = $requestData['Body']['DownloadPurchaseOrderRequest']['PurchaseOrders']['PurchaseOrder'] ?? [];

        $accepted = 0;
        $rejected = 0;
        $purchaseResults = [];
        foreach ($purchases as $purchase) {
            $transactionId = $vendor['TransactionId'] ?? '';
            try {
                DB::beginTransaction();
                $service = SfService::getService(SfInboundOrder::class);
                /** @var SfInboundOrdersService $service */
                $inbound = $service->store($purchase, $userId);
                if ($inbound->canRunEvent('accept')) {
                    $inbound->runEvent('accept');
                }
                DB::commit();

                $accepted++;
                $purchaseResults[] = [
                    'TransactionId' => $transactionId,
                    'Result'        => self::SUCCESS_CODE,
                    'Note'          => 'success'
                ];
            } catch (Throwable $th) {
                DB::rollBack();
                // 特殊处理入库单重复请求入库单幂等性给顺丰返回成功
                if ($th instanceof LogicException && $th->getCode() === SfExpressController::ERROR_DUPLICATE_RECEIPT_ID['code']) {
                    $accepted++;
                    $purchaseResults[] = [
                        'TransactionId' => $transactionId,
                        'Result'        => self::SUCCESS_CODE,
                        'Note'          => 'success'
                    ];
                } else {
                    $rejected++;
                    $purchaseResults[] = [
                        'TransactionId' => $transactionId,
                        'Result'        => self::ERROR_CODE,
                        'Note'          => $th->getMessage()
                    ];
                }
            }
        }
        $head = ($rejected > 0) ? 'PART' : 'OK';
        $message = sprintf('success: %d fail: %d', $accepted, $rejected);

        return [
            'Response' => [
                '_attr' => ['service' => $serviceName],
                'Head'  => $head,
                'Body'  => [
                    'DownloadPurchaseOrderResponse' => [
                        'AcceptedTransactions' => $accepted,
                        'RejectedTransactions' => $rejected,
                        'Message'              => $message,
                        'PurchaseOrders'       => [
                            'PurchaseOrder' => $purchaseResults
                        ]
                    ]
                ]
            ]
        ];
    }

    /**
     * @desc 入库域 - 入库单取消下发接口 - 不支持批量请求
     *
     * 3.5 入库取消下发接口
     * DOWNLOAD_CANCEL_RECEIPT_SERVICE
     *
     * @param  Request  $request
     *
     * @return array
     * @throws Throwable
     */
    public function cancel(Request $request): array
    {
        $requestData = $request->input('request');
        $routeName = Route::currentRouteName() ?? '';
        $validator = validator(
            $request->all(),
            (new InboundOrdersCancelRequest())->rules(),
            (new InboundOrdersCancelRequest())->messages()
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

        $receipt = $requestData['Body']['DownloadCancelReceiptRequest']['Receipt'] ?? [];

        $rejected = 0;
        try {
            DB::beginTransaction();
            $service = SfService::getService(SfInboundOrder::class);
            /** @var SfInboundOrdersService $service */
            $service->cancelInboundOrder($receipt);
            DB::commit();
            $result = [
                'Result' => self::SUCCESS_CODE,
                'Note'   => 'success'
            ];
        } catch (Throwable $th) {
            DB::rollBack();
            if ($th instanceof LogicException && $th->getCode() === SfExpressController::ERROR_INBOUND_ORDER_ALREADY_CANCELED['code']) {
                $result = [
                    'Result' => self::SUCCESS_CODE,
                    'Note'   => 'success'
                ];
            } else {
                $rejected++;
                $result = [
                    'Result' => self::ERROR_CODE,
                    'Note'   => $th->getMessage()
                ];
            }
        }

        $head = ($rejected > 0) ? 'PART' : 'OK';

        return [
            'Response' => [
                '_attr' => ['service' => $serviceName],
                'Head'  => $head,
                'Body'  => [
                    'DownloadCancelReceiptResponse' => [
                        'Receipt' => $result
                    ]
                ]
            ]
        ];
    }
}
