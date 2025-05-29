<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class CommodityAvailableStockRequest extends FormRequest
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
