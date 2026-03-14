<?php

namespace App\Http\Requests\Admin\UsersController;

use App\Http\Requests\Request;

class ReviewDiscountsRequest extends Request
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
