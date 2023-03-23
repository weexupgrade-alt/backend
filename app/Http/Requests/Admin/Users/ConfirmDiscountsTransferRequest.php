<?php

namespace App\Http\Requests\Admin\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfirmDiscountsTransferRequest extends FormRequest
{
    public function rules() : array
    {
        return [
            'discount_id' => [
                'required',
                'int',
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