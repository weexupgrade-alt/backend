<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class ShippingChargeCalculateRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge([
            'countryCode' => 'required',
            'postalCode'  => 'required',
            'weight'      => 'required|numeric',
            'length'      => 'required|numeric',
            'height'      => 'required|numeric',
            'width'       => 'required|numeric',
            'state'       => 'required',
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'countryCode.required' => Helper::trans('shipping-charge-calculate.rules.country-code-required'),
            'postalCode.required'  => Helper::trans('shipping-charge-calculate.rules.postal-code-required'),
            'weight.required'      => Helper::trans('shipping-charge-calculate.rules.weight-required'),
            'weight.numeric'       => Helper::trans('shipping-charge-calculate.rules.weight-numeric'),
            'length.required'      => Helper::trans('shipping-charge-calculate.rules.length-required'),
            'length.numeric'       => Helper::trans('shipping-charge-calculate.rules.length-numeric'),
            'height.required'      => Helper::trans('shipping-charge-calculate.rules.height-required'),
            'height.numeric'       => Helper::trans('shipping-charge-calculate.rules.height-numeric'),
            'width.required'       => Helper::trans('shipping-charge-calculate.rules.width-required'),
            'width.numeric'        => Helper::trans('shipping-charge-calculate.rules.width-numeric'),
            'state.required'       => Helper::trans('shipping-charge-calculate.rules.state-required'),
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}
