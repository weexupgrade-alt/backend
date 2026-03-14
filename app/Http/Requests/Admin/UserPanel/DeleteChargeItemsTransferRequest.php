<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Http\Requests\Request;

class DeleteChargeItemsTransferRequest extends Request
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
