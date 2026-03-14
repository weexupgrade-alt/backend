<?php

namespace App\Http\Requests\Traits\MessageController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class IndexRequest extends Request
{
    public function rules()
    {
        $rules = [
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ]
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }

    public function messages()
    {
        return array_merge(
            [],
            GeneralParameterValidationParams::validateWarehouseIdBig()['message'],
        );
    }
}
