<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProductsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
            ],
            'warehouse_id' => [
                'required',
                'numeric',
                'min:0',
            ],
            'mode' => [
                'required',
                'string',
                Rule::in(["bulk_commodity", "commodity"]),
            ],
            'config' => [
                'required',
                'array',
            ],
        ];
    }
}
