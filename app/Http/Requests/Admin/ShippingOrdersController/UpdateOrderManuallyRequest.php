<?php

namespace App\Http\Requests\Admin\ShippingOrdersController;

use App\Rules\SnowflakeId;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderManuallyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                new SnowflakeId('id'),
                'bail',
            ],
            'updateType' => [
                'required',
                'string',
            ],
            'orderType' => [
                'nullable',
                'string',
            ],
        ];
    }

    public function messages()
    {
        return GeneralParameterValidationParams::$validateTrackingNumber['message'];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
