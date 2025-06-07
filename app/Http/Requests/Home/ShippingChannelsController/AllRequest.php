<?php

namespace App\Http\Requests\Home\ShippingChannelsController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AllRequest extends FormRequest
{
    public function rules(): array
    {
        $rule = [
            'shipping_mark' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
        ];

        return array_merge($rule, GeneralParameterValidationParams::validateWarehouseIdBig()['rule']);
    }
}
