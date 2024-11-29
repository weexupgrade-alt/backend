<?php

namespace App\Http\Requests\Temu\OrdersController;

use App\Http\Requests\Temu\Common\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

class OrderCreateRequest extends FormRequest
{
    use CommonRequest;

    public function rules(): array
    {
        return array_merge(self::$commonRules, [
            'cwProviderCode' => 'required|string',
            'cwProviderName' => 'required|string',
            'cwCustomCode' => 'required|string',
            'cwAppKey' => 'nullable|string',                                 // temu 实际非必传
            'cwAccessToken' => 'required|string',
            'platform' => 'required|string',
            'cwWarehouseCode' => 'required|string',
            'cwWarehouseName' => 'nullable|string',
            'cwWarehouseRegionCode' => 'nullable|string',
            'logisticsProductList' => 'required|array',
            'batchOrderNo' => 'required|string',
            'estimatedDeliveryTime' => 'nullable|numeric',
            'estimatedShippingTime' => 'nullable|numeric',
            'orderList' => 'required|array',
            'orderList.*.orderSn' => 'required|string',
            'orderList.*.cwSkuCode' => 'required|string',
            'orderList.*.qty' => 'required|numeric',
            'consignee' => 'required|array',
            'consignee.receiptName' => 'required|string',
            'consignee.regionCode' => 'required|string',
            'consignee.stateName' => 'required|string',
            'consignee.cityName' => 'required|string',
            'consignee.district' => 'nullable|string',
            'consignee.addressLine1' => 'required|string',
            'consignee.addressLine2' => 'nullable|string',
            'consignee.postCode' => 'required|string',
            'consignee.houseNo' => 'nullable|string',
            'consignee.mobile' => 'nullable|string',
            'consignee.email' => 'nullable|email',
            'createOrderTs' => 'required|numeric',
        ]);
    }
}
