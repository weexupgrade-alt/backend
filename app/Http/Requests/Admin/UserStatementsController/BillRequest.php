<?php

namespace App\Http\Requests\Admin\UserStatementsController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class BillRequest extends FormRequest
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
            GeneralParameterValidationParams::$validateUserId['rule'],
        );
    }
}
