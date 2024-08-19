<?php

namespace App\Http\Controllers\Api\Temu;

use App\Exceptions\LogicException;
use App\Jobs\Temu\DeliveryFeeCalcPush;
use App\Models\Temu\TemuQueryDeliveryFeeCalc;
use App\Services\Notify\TemuNotify;
use App\Services\Temu\Abstract\TemuService;
use App\Services\Temu\Business\TemuQueryDeliveryFeeCalcService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryFeeController extends TemuController
{
    /**
     * @desc 6.1 运费预估查询
     * bg.certified.warehouse.delivery.fee.calc
     * @param Request $request
     * @return array
     */
    public function deliveryFeeCalc(Request $request)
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

            $splitOrder = $this->splitOrder($formatData);
            $requestData['splitOrderList'] = $splitOrder->toArray();

            DB::beginTransaction();
            /** @var TemuQueryDeliveryFeeCalcService $service */
            $service = TemuService::getService(TemuQueryDeliveryFeeCalc::class);
            $feeCalc = $service->store($requestData);
            DeliveryFeeCalcPush::dispatch($feeCalc)->onQueue('temu:delivery-fee-calc');
            DB::commit();
            return [
                'success' => true,
                'errorCode' => 0,
                'serverTime' => time(),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            $message = $e->getMessage();
            if ($e instanceof ValidationException) {
                $message = join(',', $e->validator->errors()->all());
            }
            TemuNotify::responseError(self::DELIVERY_FEE_CALC_ERROR['code'] . ':' . $message);
            return [
                'success' => false,
                'errorCode' => self::DELIVERY_FEE_CALC_ERROR['code'],
                'errorMsg' => self::DELIVERY_FEE_CALC_ERROR['msg'],
                'serverTime' => time(),
                'errorMessage' => $message
            ];
        }
    }


    /**
     * @desc 拆单
     * @param Collection $formatData
     * @return Collection
     */
    private function splitOrder(Collection $formatData): Collection
    {
        //        1. 按照批次进行费用信息返回
        //        2. 同一个 orderSn 可能有多个 sku
        //        3. 不同的 orderSn 可能存在相同的 sku
        //        4. 不同的 orderSn 组成一个批次
        //        5. 可以把不同的 orderSn 放到一个包裹里面(拆单)
        // TODO:后期确认后需要按规则拆单，并且保证拆单结果可以正常出单,如果失败直接抛出异常
        return $formatData->map(function (array $item) {
            return [
                'orderInfo' => $item['orderInfo'],
                'splitOrder' => $this->splitLogic($item['orderList'], $item['orderInfo'])
            ];
        });
    }
}
