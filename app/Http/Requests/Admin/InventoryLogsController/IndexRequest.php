<?php

namespace App\Http\Requests\Admin\InventoryLogsController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class IndexRequest extends Request
{
    public function rules(): array
    {
        $rules = [
            'containerId' => [
                'nullable',
                'string',
            ],
            'multiSkuOrBarCode' => [
                'nullable',
                'string',
            ],
            'queryType' => [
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
            GeneralParameterValidationParams::validateQueryUserIdBig()['rule'],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }
}
