<?php

namespace App\Http\Requests\Home\ShippingOrdersController;

use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class EditOrderManuallyRequest extends Request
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
