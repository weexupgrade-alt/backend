<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class ConfirmDiscountsTransferRequest extends Request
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
