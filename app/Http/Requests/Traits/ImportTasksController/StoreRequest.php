<?php

namespace App\Http\Requests\Traits\ImportTasksController;

use App\Http\Requests\Request;

class StoreRequest extends Request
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
