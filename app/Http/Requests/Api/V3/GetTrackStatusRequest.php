<?php

namespace App\Http\Requests\Api\V3;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class GetTrackStatusRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge([
            'multiTrackingNumbers' => 'required|string',
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'multiTrackingNumbers.string'   => '运单号或柜号必须是字符串',
            'multiTrackingNumbers.required' => '运单号或柜号必须填写',
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}
