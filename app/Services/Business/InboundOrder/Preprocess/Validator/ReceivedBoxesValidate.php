<?php

namespace App\Services\Business\InboundOrder\Preprocess\Validator;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;

class ReceivedBoxesValidate
{
    public static function rules(): array
    {
        $rules = [
            'trackingNo' => [
                'nullable',
                'max:255'
            ],
            'entryId' => [
                'nullable',
                'string',
                'max:255',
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
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule'],
            GeneralParameterValidationParams::validateUserIdBig()['rule']
        );
    }

    public static function messages(): array
    {
        return array_merge(
            [],
            GeneralParameterValidationParams::validateWarehouseIdBig()['message']
        );
    }
}
