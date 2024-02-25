<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class FiltersRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'filterId' => [
                'string',
                'required',
            ],
        ];
    }
}
