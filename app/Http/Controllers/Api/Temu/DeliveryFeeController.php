<?php

namespace App\Http\Controllers\Api\Temu;

use App\Helper;
use App\Http\Requests\Temu\DeliveryFeeController\FeeCalcRequest;
use App\Jobs\Temu\DeliveryFeeCalcPush;
use App\Models\Temu\TemuQueryDeliveryFeeCalc;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract\TemuService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuQueryDeliveryFeeCalcService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class DeliveryFeeController extends TemuController
{
    /**
     * @desc 6.1 运费预估查询
     * bg.certified.warehouse.delivery.fee.calc
     *
     * @param  FeeCalcRequest  $request
     *
     * @return array
     * @throws Throwable
     */
    public function deliveryFeeCalc(FeeCalcRequest $request)
    {
        $requestData = $request->all();
        $requestData['user_id'] = auth()->id();
        try {
            // 前提条件 同一个批次的订单必须在同一个仓库使用同一个的物流
            $batchOrderInfoList = $requestData['batchOrderInfoList'];
            // 格式化数据 按照批次 id 分组 每个批次下的订单按照 orderSn 分组
            $formatData = collect($batchOrderInfoList)->groupBy('batchId')->map(fn ($item) => [
                'orderInfo' => [
                    'regionCode' => $requestData['regionCode'],
                    'stateName' => $requestData['stateName'],
                    'cityName' => $requestData['cityName'],
                    'postCode' => $requestData['postCode'],
                    'cwWarehouseCode' => $item->first()['cwWarehouseCode'],
                    'logisticsProductCode' => $item->first()['logisticsProductCode']

                ],
                'orderList' => $item->pluck('orderList')->flatten(1)->groupBy('orderSn')->toArray()
            ]);
            // 对每个批次下的订单进行拆分
            $splitOrder = $this->splitOrder($formatData);
            $requestData['batchGroupSplit'] = $splitOrder->toArray();

            DB::beginTransaction();
            /** @var TemuQueryDeliveryFeeCalcService $service */
            $service = TemuService::getService(TemuQueryDeliveryFeeCalc::class);
            $feeCalc = $service->store($requestData);
            DeliveryFeeCalcPush::dispatch($feeCalc, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:delivery-fee-calc')->afterCommit();
            DB::commit();
            return [
                'success' => true,
                'errorCode' => 0,
                'serverTime' => time(),
            ];
        } catch (Throwable $e) {
            DB::rollBack();
            $message = $e->getMessage();
            if ($e instanceof ValidationException) {
                $message = join(',', $e->validator->errors()->all());
            }
            TemuNotify::responseError(self::DELIVERY_FEE_CALC_ERROR['code'] . ':' . $message, $e);
            return [
                'success' => false,
                'errorCode' => self::DELIVERY_FEE_CALC_ERROR['code'],
                'errorMsg' => self::DELIVERY_FEE_CALC_ERROR['msg'],
                'serverTime' => time()
            ];
        }
    }


    /**
     * @desc batchGroup -> batch -> orderList
     * @param Collection $formatData
     * @return Collection
     */
    private function splitOrder(Collection $formatData): Collection
    {
        return $formatData->map(function (array $item) {
            return [
                'orderInfo' => $item['orderInfo'],
                'splitOrder' => $this->splitLogic($item['orderList'])
            ];
        });
    }
}
