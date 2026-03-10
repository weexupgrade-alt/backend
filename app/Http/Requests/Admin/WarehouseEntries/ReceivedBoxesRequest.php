<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class ReceivedBoxesRequest extends Request
{
    public function rules()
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

    public function message()
    {
        return array_merge(
            [],
            GeneralParameterValidationParams::validateWarehouseIdBig()['message']
        );
    }
}
