<?php

namespace App\Http\Requests\Temu\DeliveryFeeController;

use App\Http\Requests\Temu\Common\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

class FeeCalcRequest extends FormRequest
{
    use CommonRequest;

    public function rules(): array
    {
        return array_merge(self::$commonRules, [
            'cwProviderCode' => 'required|string',
            'cwProviderName' => 'required|string',
            'cwCustomCode' => 'required|string',
            'cwAppKey' => 'nullable|string',
            'cwAccessToken' => 'required|string',
            'platform' => 'required|string',
            'regionCode' => 'required|string',
            'stateName' => 'nullable|string',
            'cityName' => 'nullable|string',
            'postCode' => 'required|string',
            'batchGroupId' => 'required|string',
            'batchOrderInfoList' => 'required|array',
            'batchOrderInfoList.*.batchId' => 'required|string',
            'batchOrderInfoList.*.cwWarehouseCode' => 'required|string',
            'batchOrderInfoList.*.logisticsProductCode' => 'nullable|string',
            'batchOrderInfoList.*.orderList' => 'required|array',
            'batchOrderInfoList.*.orderList.*.cwSkuCode' => 'required|string',
            'batchOrderInfoList.*.orderList.*.qty' => 'required|numeric',
        ]);
    }
}
