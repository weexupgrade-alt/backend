<?php

namespace App\Http\Requests\Temu\CustomerLabelOrdersController;

use App\Http\Requests\Temu\Common\CommonRequest;
use App\Http\Requests\Request;

class OrderCreateWithLabelRequest extends Request
{
    use CommonRequest;

    public function rules(): array
    {
        return array_merge(self::$commonRules, [
            'batchOrderNo' =>  'required|string',
            'orderList' =>  'required|array',
            'cwProviderCode' => 'required|string',
            'cwProviderName' => 'required|string',
            'cwCustomCode' => 'required|string',
            'platform' => 'required|string',
            'cwWarehouseCode' => 'required|string',
            'cwWarehouseName' => 'nullable|string',
            'cwAppKey' => 'nullable|string',
            'cwAccessToken' => 'nullable|string',
            'cwWarehouseRegionCode' => 'nullable|string',
            'logisticsProductList' => 'nullable|array',
            'estimatedDeliveryTime' => 'nullable|numeric',
            'estimatedShippingTime' => 'nullable|numeric',
            'carrierName' => 'required|string',
            'trackingNumber' => 'required|string',
            'shippingLabel' => 'required|string',
            'imgType' => 'required|string',
            'imgRotateDegree' => 'nullable|numeric',
            'carrierService' => 'nullable|string',
            'createOrderTs' => 'nullable|numeric',
        ]);
    }
}
