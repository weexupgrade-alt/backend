<?php

namespace App\Http\Requests\Admin\StatisticalDataController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfitDetailsRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'created_at' => [
                'required',
                'date',
            ],
            'export' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean),
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::$validateAdminUserId['rule'],
            GeneralParameterValidationParams::$validateUserId['rule'],
        );
    }
}
