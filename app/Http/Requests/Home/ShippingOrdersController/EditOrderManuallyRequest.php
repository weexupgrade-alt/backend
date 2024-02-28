<?php

namespace App\Http\Requests\Home\ShippingOrdersController;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EditOrderManuallyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'orderType' => [
                'nullable',
                'string',
                Rule::in([
                    'outbound',
                    'return-order',
                ]),
            ],
            'id' => [
                'required',
                'numeric',
                'min:1',
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
