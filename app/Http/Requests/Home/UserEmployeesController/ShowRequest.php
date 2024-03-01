<?php

namespace App\Http\Requests\Home\UserEmployeesController;

use Illuminate\Foundation\Http\FormRequest;

class ShowRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'user_employee' => [
                'required',
                'numeric',
                'min:1',
            ],
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'user_employee' => $this->route('user_employee'),
        ]);
    }
}
