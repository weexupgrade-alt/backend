<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfUserService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Http\Request;
use App\Models\SfExpress\SfUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Throwable;

class UsersController extends SfExpressController
{
    /**
     * @desc 创建供应商信息
     *
     * 3.2 供应商下发接口 DOWNLOAD_VENDOR_SERVICE
     *
     * @param  Request  $request
     *
     * @return array
     * @throws Throwable
     */
    public function store(Request $request): array
    {
        $requestData = $request->input('request');
        $routeName = Route::currentRouteName() ?? '';

        // 校验服务名称
        $serviceName = $requestData['_attr']['service'] ?? 'UNKNOWN_SERVICE';
        $shouldServiceName = self::getServiceNameByRoute($routeName);
        if ($serviceName !== $shouldServiceName) {
            return SfTools::baseErrorResponseStructure($routeName, self::ERROR_SERVICE_MISMATCH);
        }

        $userId = (int)(Auth::id() ?? 0);
        $vendors = $requestData['Body']['DownloadVendorRequest']['Vendors']['Vendor'] ?? [];

        $accepted = 0;
        $rejected = 0;
        $vendorResults = [];

        foreach ($vendors as $vendor) {
            $transactionId = $vendor['TransactionId'] ?? '';
            try {
                DB::beginTransaction();
                $service = SfService::getService(SfUser::class);
                /** @var SfUserService $service */
                $service->storeSfUser($vendor, $userId);
                DB::commit();

                $accepted++;
                $vendorResults[] = [
                    'TransactionId' => $transactionId,
                    'Result'        => self::SUCCESS_CODE,
                    'Note'          => 'success'
                ];
            } catch (Throwable $th) {
                DB::rollBack();
                $rejected++;
                $vendorResults[] = [
                    'TransactionId' => $transactionId,
                    'Result'        => self::ERROR_CODE,
                    'Note'          => $th->getMessage()
                ];
            }
        }
        $head = ($rejected > 0) ? 'PART' : 'OK';
        $message = sprintf('Vendor success: %d fail: %d', $accepted, $rejected);

        return [
            'Response' => [
                '_attr' => ['service' => $serviceName],
                'Head'  => $head,
                'Body'  => [
                    'DownloadVendorResponse' => [
                        'AcceptedTransactions' => $accepted,
                        'RejectedTransactions' => $rejected,
                        'Message'              => $message,
                        'Vendors'              => [
                            'Vendor' => $vendorResults
                        ]
                    ]
                ]
            ]
        ];
    }
}
