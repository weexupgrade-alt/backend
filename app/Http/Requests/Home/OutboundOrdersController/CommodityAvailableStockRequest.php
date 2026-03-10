<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class CommodityAvailableStockRequest extends Request
{
    public function rules(): array
    {
        $rule = [
            'multiSkuOrBarCode' => [
                'required',
                'string',
            ],
        ];

        return array_merge($rule, GeneralParameterValidationParams::validateWarehouseIdBig()['rule']);
    }
}
