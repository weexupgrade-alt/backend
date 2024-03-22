<?php

namespace App\Http\Requests\Admin\StatisticalDataController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class UserBillsRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'type' => [
                'nullable',
                'string',
            ],
            'take' => [
                'nullable',
                'string',
            ],
        ];
        return array_merge($rules, GeneralParameterValidationParams::$validateUserIdBig['rule']);
    }
}
