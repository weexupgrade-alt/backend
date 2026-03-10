<?php

namespace App\Http\Requests\Traits\BackendTaskController;

use App\Http\Requests\Request;

class DetailsRequest extends Request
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
