<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'queryOrderId' => [
                'nullable',
                'alpha_dash',
            ],
            'queryIsMultiOrder' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'queryHasPackage' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'queryShippingChannel' => [
                'nullable',
                'alpha_dash',
            ],
            'barCode' => [
                'nullable',
                'alpha_dash',
            ],
            'sortArea' => [
                'nullable',
                'string',
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::$validateQueryUserIdBig['rule'],
            GeneralParameterValidationParams::$validateWarehouseIdBig['rule']
        );
    }
}
