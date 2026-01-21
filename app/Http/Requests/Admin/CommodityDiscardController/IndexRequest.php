<?php

namespace App\Http\Requests\Admin\CommodityDiscardController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class IndexRequest extends Request
{
    public function rules(): array
    {
        $rules = [
            'state' => [
                'nullable',
                'integer',
            ],
            'multiSkuOrBarCode' => [
                'nullable',
                'string',
            ],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateUserIdBig()['rule'],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }
}
