<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;

class DeleteChargeItemsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'string',
                'required',
            ],
            'package_id' => [
                'numeric',
                'required',
            ],
            'user_id' => [
                'numeric',
                'nullable',
                'min:80000',
            ],
            'warehouse_id' => [
                'numeric',
                'nullable',
                "min:1",
            ],
            'full_delete' => [
                'boolean',
                'required',
            ],
        ];
    }
}
