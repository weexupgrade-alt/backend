<?php

namespace App\Http\Requests\Home\DirectOrdersController;

use Illuminate\Foundation\Http\FormRequest;

class ShowRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'numeric',
                'min:1'
            ]
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('direct_order')
        ]);
    }
}
