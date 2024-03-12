<?php

namespace App\Http\Requests\Admin\ShippingOrdersController;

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
