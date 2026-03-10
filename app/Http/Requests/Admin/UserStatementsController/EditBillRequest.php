<?php

namespace App\Http\Requests\Admin\UserStatementsController;

use App\Http\Requests\Request;

class EditBillRequest extends Request
{
    public function rules(): array
    {
        return [
           'id' => [
               'required',
               'integer',
               'min:1',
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
