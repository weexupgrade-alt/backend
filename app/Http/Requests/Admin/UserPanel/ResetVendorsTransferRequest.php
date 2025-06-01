<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;

class ResetVendorsTransferRequest extends FormRequest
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
