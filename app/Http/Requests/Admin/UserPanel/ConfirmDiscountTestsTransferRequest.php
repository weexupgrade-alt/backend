<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfirmDiscountTestsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'verify_status' => [
                'required',
                'string',
                Rule::in(["confirm", "reject"]),
            ],
            'discount_test_id' => [
                'required',
                'numeric',
            ],
            'remark' => [
                'string'
            ],
        ];
    }
}
