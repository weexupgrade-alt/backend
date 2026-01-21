<?php

namespace App\Http\Requests\Traits\AdminWarehouseEntriesController;

use App\Http\Requests\Request;

class SearchRequest extends Request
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
