<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryErrorsController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class IndexRequest extends Request
{
    public function rules(): array
    {
        return [
            GeneralParameterValidationParams::validateQueryUserIdBig()['rule'],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule'],
            GeneralParameterValidationParams::validateTrackingNoBig()['rule'],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
        ];
    }
}
