<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class ConfirmDiscountTestsTransferRequest extends Request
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
