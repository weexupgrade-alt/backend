<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TakeVendorsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'string',
            ],
            'warehouse_id' => [
                'numeric',
                'min:0',
            ],
            'mode' => [
                'string',
                Rule::in(["shipping", "commodity", "bulk_commodity"]),
            ],
            'key' => [
                'string',
            ],
        ];
    }
}
