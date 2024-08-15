<?php

namespace App\Http\Controllers\Api\Temu;

use App\Exceptions\LogicException;
use App\Jobs\Temu\DeliveryFeeCalcPush;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class DeliveryFeeController extends TemuController
{
    public function deliveryFeeCalc(Request $request)
    {

        $requestData = $this->getRequestBody($request);
        // 前提条件 同一个批次的订单必须在同一个仓库使用同一个的物流
        $batchOrderInfoList = $requestData['batchOrderInfoList'];
        // 格式化数据 按照批次 id 分组 每个批次下的订单按照 orderSn 分组
        $formatData = collect($batchOrderInfoList)->groupBy('batchId')->map(fn($item) => [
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

        try {
            $splitOrder = $this->splitOrder($formatData);
            DeliveryFeeCalcPush::dispatch($splitOrder, $requestData)->onQueue('temu:delivery-fee-calc');
            return [
                'success' => true,
                'errorCode' => 0,
                'serverTime' => time(),
            ];
        } catch (LogicException $e) {
            return [
                'success' => false,
                'errorCode' => $e->getCode(),  // TODO:错误码
                'errorMsg' => $e->getMessage(), // TODO:错误信息
                'serverTime' => time(),
                'errorMessage' => $e->getMessage()
            ];
        }
    }


    /**
     * @desc 获取请求体
     * @param Request $request
     * @return array
     */
    private function getRequestBody(Request $request): array
    {
        $cwProviderCode = $request->json('cwProviderCode');             // 服务商code
        $cwProviderName = $request->json('cwProviderName');             // 服务商名称
        $cwCustomCode = $request->json('cwCustomCode');                 // 货主code
        $cwAppKey = $request->json('cwAppKey');                         // appKey
        $cwAccessToken = $request->json('cwAccessToken');               // accessToken
        $regionCode = $request->json('regionCode');                     // 区域code
        $stateName = $request->json('stateName');                       // 州名
        $cityName = $request->json('cityName');                         // 城市名
        $postCode = $request->json('postCode');                         // 邮编
        $batchGroupId = $request->json('batchGroupId');                 // 批次组id
        $batchOrderInfoList = $request->json('batchOrderInfoList');     // 批次订单信息列表
        $userId = auth()->id() ?? 80000;

        return compact('cwProviderCode', 'cwProviderName', 'cwCustomCode', 'cwAppKey', 'cwAccessToken', 'regionCode', 'stateName', 'cityName', 'postCode', 'batchGroupId', 'batchOrderInfoList', 'userId');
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
