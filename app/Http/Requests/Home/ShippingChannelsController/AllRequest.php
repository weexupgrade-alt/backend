<?php

namespace App\Http\Requests\Home\ShippingChannelsController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class AllRequest extends FormRequest
{
    public function rules(): array
    {
        $rule = [
            'shipping_mark' => [
                'boolean',
            ],
        ];

        return array_merge($rule, GeneralParameterValidationParams::$validateWarehouseIdBig['rule']);
    }
}
