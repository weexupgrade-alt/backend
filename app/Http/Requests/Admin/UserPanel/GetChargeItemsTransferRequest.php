<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;

class GetChargeItemsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'string',
                'nullable',
            ],
            'package_id' => [
                'numeric',
                "min:0",
                'nullable',
            ],
            'user_id' => [
                'numeric',
                'nullable',
                'min:80000',
            ],
            'warehouse_id' => [
                'numeric',
                'nullable',
                "min:0",
            ],
        ];
    }
}
