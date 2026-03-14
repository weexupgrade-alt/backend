<?php

namespace App\Http\Requests\Home\InventoryLogsController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class IndexRequest extends Request
{
    public function rules(): array
    {
        $rule = [
            'queryType' => [
                'nullable',
                Rule::in(['in', 'out'])
            ],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
            'exportExcel' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'multiSkuOrBarCode' => [
                'nullable',
                'string',
            ],
        ];

        return array_merge($rule, GeneralParameterValidationParams::validateWarehouseIdBig()['rule']);
    }
}
