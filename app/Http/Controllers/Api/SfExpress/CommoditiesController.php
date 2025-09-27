<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Http\Requests\SfExpress\CommoditiesController\CommodityCreateRequest;
use App\Models\SfExpress\SfCommodity;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfCommodityService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Throwable;

class CommoditiesController extends SfExpressController
{
    /**
     * @desc 3.1 商品下发接口
     * DOWNLOAD_ITEM_SERVICE
     *
     * @param  Request  $request
     *
     * @return array
     * @throws Throwable
     */
    public function commodityCreate(Request $request): array
    {
        $routeName = Route::currentRouteName() ?? '';

        $validator = validator(
            $request->all(),
            (new CommodityCreateRequest())->rules(),
            (new CommodityCreateRequest())->messages()
        );
        if ($validator->fails()) {
            $message = self::ERROR_VALIDATION_FAILED;
            $message['message'] = $validator->errors()->first();
            return SfTools::baseErrorResponseStructure($routeName, $message);
        }
        $requestData = $request->input('request');

        // 校验服务名称
        $serviceName = $requestData['_attr']['service'] ?? 'UNKNOWN_SERVICE';
        $shouldServiceName = self::getServiceNameByRoute($routeName);
        if ($serviceName !== $shouldServiceName) {
            return SfTools::baseErrorResponseStructure($routeName, self::ERROR_SERVICE_MISMATCH);
        }

        $userId = Auth::id() ?? 0;
        $items = $requestData['Body']['DownloadOmsItemRequest']['Items']['Item'] ?? [];

        $accepted = 0;
        $rejected = 0;
        $itemResults = [];

        foreach ($items as $item) {
            $transactionId = $item['TransactionId'] ?? '';
            try {
                DB::beginTransaction();
                $service = SfService::getService(SfCommodity::class);
                /** @var SfCommodityService $service */
                $sfCommodity = $service->storeSfCommodity($item, $userId);
                if ($sfCommodity->canRunEvent('accept')) {
                    $sfCommodity->runEvent('accept');
                }
                DB::commit();

                $accepted++;
                $itemResults[] = [
                    'TransactionId' => $transactionId,
                    'Result'        => self::SUCCESS_CODE,
                    'Note'          => 'success'
                ];
            } catch (Throwable $th) {
                DB::rollBack();
                $rejected++;
                $itemResults[] = [
                    'TransactionId' => $transactionId,
                    'Result'        => self::ERROR_CODE,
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
                    'DownloadOmsItemResponse' => [
                        'AcceptedTransactions' => $accepted,
                        'RejectedTransactions' => $rejected,
                        'Message'              => $message,
                        'Items'                => [
                            'Item' => $itemResults
                        ]
                    ]
                ]
            ]
        ];
    }
}
