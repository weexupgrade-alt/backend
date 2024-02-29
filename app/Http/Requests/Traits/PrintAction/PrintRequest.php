<?php

namespace App\Http\Requests\Traits\PrintAction;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PrintRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'ids' => [
                'required',
                'array',
            ],
            'ids.*' => [
                'required',
                'numeric',
            ],
            'nums' => [
                'numeric',
            ],
            'style' => [
                Rule::in(['Product85', 'Product84', 'Product83', 'ProductBL', 'ProductHL', 'ProductHM', 'ProductHS', 'custom']),
            ],
        ];
    }
}
