<?php

namespace App\Http\Requests\Admin\OrderItem;

use Illuminate\Foundation\Http\FormRequest;

class PutAwayShelvesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'shelves_data' => [
                'required',
                'array',
            ],
            'stocktake_id' => [
                'required',
                'int',
            ],
        ];
    }
}
