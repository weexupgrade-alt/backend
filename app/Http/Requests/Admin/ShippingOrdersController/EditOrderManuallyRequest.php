<?php

namespace App\Http\Requests\Admin\ShippingOrdersController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class EditOrderManuallyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'orderType' => [
                'nullable',
                'string',
            ],
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('id'),
            ],
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
