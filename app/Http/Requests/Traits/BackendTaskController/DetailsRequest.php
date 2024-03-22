<?php

namespace App\Http\Requests\Traits\BackendTaskController;

use Illuminate\Foundation\Http\FormRequest;

class DetailsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer'
            ]
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}
