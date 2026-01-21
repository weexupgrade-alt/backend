<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Http\Requests\Request;

class ResetVendorsTransferRequest extends Request
{
    public function rules(): array
    {
        return [
            'vendor_id' => [
                'required',
                'numeric',
            ],
        ];
    }
}
