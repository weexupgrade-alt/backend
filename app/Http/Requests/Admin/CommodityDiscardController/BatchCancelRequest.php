<?php

namespace App\Http\Requests\Admin\CommodityDiscardController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class BatchCancelRequest extends Request
{
    public function rules(): array
    {
        $rules = [
            'ids' => [
                'nullable',
                'array',
            ],
            'state' => [
                'nullable',
                'integer',
            ],
            'multiSkuOrBarCode' => [
                'nullable',
                'string',
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateUserIdBig()['rule'],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }
}
