<?php

namespace App\Http\Requests\Admin\ActivityLogController;

use App\AdminRole;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class ListRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'perPage' => [
                'nullable',
                'integer',
                'min:1'
            ],
            'page' => [
                'nullable',
                'integer',
                'min:1'
            ],
            'identifier' => [
                'required',
                'letters',
                'min:1',
                'max:50'
            ],
            'causer_type' => [
                'nullable',
                'string'
            ],
            'causer_id' => [
                'nullable',
                'number',
                'gt:0'
            ],
        ];
    }
}
