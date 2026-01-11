<?php

namespace App\Http\Requests\Admin\ReturnOrdersController;

use App\Rules\IntegerArraySnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'queryOrderId' => [
                'nullable',
                'string',
            ],
            'state' => [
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
                },
            ],
            'ids' => [
                'nullable',
                'string',
                new IntegerArraySnowflakeId('ids'),
            ],
            'reference' => [
                'nullable',
                'string',
            ],
            'SKU' => [
                'nullable',
                'string',
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateQueryUserIdBig()['rule'],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }
}
