<?php

namespace App\Http\Requests\Admin\UserStatementsController;

use Illuminate\Foundation\Http\FormRequest;

class GetUserIdFromOrderIdRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'alpha_dash',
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
