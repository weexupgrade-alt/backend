<?php

namespace App\Http\Requests\Admin\StatisticalDataController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfitStatementsRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'cashed-out' => Rule::in(GeneralParameterValidationParams::$validateBoolean),
        ];
        return $rules;
    }
}
