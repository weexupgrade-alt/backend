<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfirmVendorsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'vendor_id' => [
                'required',
                'numeric',
                'min:0'
            ],
            'remark' => [
                'nullable',
                'string'
            ],
            'verify_status' => [
                'required',
                Rule::in(["confirm", "reject"]),
            ],
        ];
    }
}
