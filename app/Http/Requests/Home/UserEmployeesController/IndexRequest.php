<?php

namespace App\Http\Requests\Home\UserEmployeesController;

use App\Http\Requests\Request;

class IndexRequest extends Request
{
    public function rules(): array
    {
        return [
            'username' => [
                'nullable',
                'string',
            ],
            'name' => [
                'nullable',
                'string',
            ],
            'id' => [
                'numeric',
                'min:1',
            ],
            'status' => [
                'nullable',
                'string',
            ],
        ];
    }
}
