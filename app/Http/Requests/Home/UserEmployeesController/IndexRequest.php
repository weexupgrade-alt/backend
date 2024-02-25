<?php

namespace App\Http\Requests\Home\UserEmployeesController;

use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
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
