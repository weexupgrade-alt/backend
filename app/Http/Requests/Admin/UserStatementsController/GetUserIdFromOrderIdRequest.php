<?php

namespace App\Http\Requests\Admin\UserStatementsController;

use App\Http\Requests\Request;

class GetUserIdFromOrderIdRequest extends Request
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
