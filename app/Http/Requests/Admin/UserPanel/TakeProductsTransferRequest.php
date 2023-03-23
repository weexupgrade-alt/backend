<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TakeProductsTransferRequest extends FormRequest
{
    public function rules() : array
    {
        return [
            'name' => [
                'required',
                'string',
            ],
            'warehouse_id' => [
                'numeric',
            ],
            'mode' => [
                'string',
                Rule::in(["bulk_commodity", "commodity"]),
            ],
            'key' => [
                'string',
            ],
        ];
    }
}