<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use Illuminate\Foundation\Http\FormRequest;

class CheckInventoriesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'ids' => [
                'required',
                'string'
            ],
        ];
    }
}
