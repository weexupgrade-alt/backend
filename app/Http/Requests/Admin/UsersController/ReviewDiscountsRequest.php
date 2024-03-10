<?php

namespace App\Http\Requests\Admin\UsersController;

use Illuminate\Foundation\Http\FormRequest;

class ReviewDiscountsRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'id' => [
                'required',
                'integer',
                'min:80000'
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
