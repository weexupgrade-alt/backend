<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;

class GetUsersTransferRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'id' => [
                'required',
                'integer',
                'min:1',
            ],
        ];
        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
