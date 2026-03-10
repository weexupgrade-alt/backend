<?php

namespace App\Http\Requests\Admin\UserStatementsController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class BillRequest extends Request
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
            ]
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateUserId()['rule'],
        );
    }
}
