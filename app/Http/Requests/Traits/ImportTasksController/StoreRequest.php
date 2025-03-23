<?php

namespace App\Http\Requests\Traits\ImportTasksController;

use Illuminate\Foundation\Http\FormRequest;

class StoreRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'file' => [
                'required',
            ],
            'type' => [
                'nullable',
                'string',
            ],
            'params' => [
                'nullable',
                'string',
            ]
        ];
    }
}
