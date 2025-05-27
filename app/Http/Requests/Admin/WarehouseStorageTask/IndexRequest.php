<?php

namespace App\Http\Requests\Admin\WarehouseStorageTask;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
            'source_type' => [
                'nullable',
                'string',
            ],
            'status' => [
                'nullable',
                'string',
            ],
            'barCode' => [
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
