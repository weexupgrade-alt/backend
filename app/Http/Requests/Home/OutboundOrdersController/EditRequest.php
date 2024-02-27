<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use Illuminate\Foundation\Http\FormRequest;

class EditRequest extends FormRequest
{
    public function rules(): array
    {
        return [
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
            'id' => $this->route('outbound_order'),
        ]);
    }
}
