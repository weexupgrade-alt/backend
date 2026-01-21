<?php

namespace App\Http\Requests\Admin\HomeController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class RevisionableRequest extends Request
{
    public function rules(): array
    {
        $rule = [
            'queryUserId' => [
                'integer'
            ],
            'queryModelId' => [
                'integer'
            ],
            'queryModelType' => [
                'nullable',
                'string'
            ],
            'queryURL' => [
                'nullable',
                'string'
            ],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
        ];
        return $rule;
    }
}
