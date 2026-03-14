<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Request;

class FiltersRequest extends Request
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
