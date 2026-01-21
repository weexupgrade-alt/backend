<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Http\Requests\Request;

class GetUsersTransferRequest extends Request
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
