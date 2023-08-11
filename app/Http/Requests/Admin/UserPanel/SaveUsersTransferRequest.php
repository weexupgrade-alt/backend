<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveUsersTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'bill_term' => [
                'numeric',
                'min:0',
            ],
            'bill_term_type' => [
                'required',
                'string',
                Rule::in(["cycled", "monthly", "none"]),
            ],
            'dead_term' => [
                'numeric',
            ],
            'credit' => [
                'numeric',
            ],
            'wallets' => [
                'array',
                'required',
            ],
        ];
    }
}
