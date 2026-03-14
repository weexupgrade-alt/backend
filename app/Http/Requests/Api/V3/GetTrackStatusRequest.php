<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class GetTrackStatusRequest extends Request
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
            'multiTrackingNumbers.string'   => Helper::trans('get-track-status.messages.tracking-number-must-be-string'),
            'multiTrackingNumbers.required' => Helper::trans('get-track-status.messages.tracking-number-required'),
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}
