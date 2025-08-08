<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;

class DeleteChargeItemsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'item_id' => [
                'numeric',
                'required',
            ],
            'full_delete' => [
                'boolean',
                'required',
            ],
        ];
    }
}
