<?php

namespace App\Http\Requests\Home\CommodityDiscardController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class BatchConfirmRequest extends Request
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
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }
}
