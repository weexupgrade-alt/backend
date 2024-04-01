<?php

namespace App\Http\Requests\Admin\UserStatementsController;

use Illuminate\Foundation\Http\FormRequest;

class EditBillRequest extends FormRequest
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
