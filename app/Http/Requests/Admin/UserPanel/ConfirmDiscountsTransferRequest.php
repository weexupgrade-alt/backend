<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfirmDiscountsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'discount_id' => [
                'required',
                'numeric',
                'min:0'
            ],
            'remark' => [
                'string'
            ],
            'verify_status' => [
                'required',
                Rule::in(["confirm", "reject"]),
            ],
        ];
    }
}
