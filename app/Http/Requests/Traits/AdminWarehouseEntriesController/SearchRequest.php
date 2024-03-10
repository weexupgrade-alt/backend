<?php

namespace App\Http\Requests\Traits\AdminWarehouseEntriesController;

use Illuminate\Foundation\Http\FormRequest;

class SearchRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'nullable',
                'string',
            ]
        ];
    }
}
