<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveVendorsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
            ],
            'config' => [
                'required',
                'array',
            ],
            'warehouse_id' => [
                'required',
                'numeric',
                'min:0',
            ],
            'mode' => [
                'required',
                'string',
                Rule::in(["shipping", "commodity", "bulk_commodity"]),
            ],
        ];
    }
}
