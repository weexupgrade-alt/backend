<?php

namespace App\Http\Requests\Home\ReturnOrdersController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rule = [
            'state' => [
                'nullable',
                'string',
            ],
            'queryOrderId' => [
                'nullable',
                'string',
            ],
            'exportExcel' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                }
            ],
            'SKU' => [
                'nullable',
                'string',
            ],
        ];
        return array_merge($rule, GeneralParameterValidationParams::validateWarehouseIdBig()['rule']);
    }
}
