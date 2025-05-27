<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryErrorsController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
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
