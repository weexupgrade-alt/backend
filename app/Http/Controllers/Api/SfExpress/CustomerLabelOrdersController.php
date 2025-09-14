<?php

namespace App\Http\Controllers\Api\SfExpress;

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

        // 校验服务名称
        $serviceName = $requestData['_attr']['service'] ?? 'UNKNOWN_SERVICE';
        $shouldServiceName = self::getServiceNameByRoute($routeName);
        if ($serviceName !== $shouldServiceName) {
            return SfTools::baseErrorResponseStructure($routeName, self::ERROR_SERVICE_MISMATCH);
        }

        $userId = Auth::id() ?? 0;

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
                    'Result'        => 1,
                    'Note'          => 'success'
                ];
            } catch (Throwable $th) {
                DB::rollBack();
                $rejected++;
                $itemResults[] = [
                    'TransactionId' => $transactionId,
                    'Result'        => 0,
                    'Note'          => $th->getMessage()
                ];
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
}
