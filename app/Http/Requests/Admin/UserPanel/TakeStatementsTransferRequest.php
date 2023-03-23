<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TakeStatementsTransferRequest extends FormRequest
{
    public function rules()
    {
        return [
            'user_id' => [
                'required',
                'numeric',
                'min:80000',
            ],
            'warehouse_id' => [
                'numeric',
                "min:0",
            ],
            'statement_id' => [
                'string',
            ],
            'order_id' => [
                'string',
            ],
            'created_from' => [
                'required',
                'date',
            ],
            'created_to' => [
                'required',
                'date',
            ],
            'direction' => [
                Rule::in(["in", "out"]),
            ],
            'page' => [
                'numeric',
            ],
            'per_page' => [
                'numeric',
            ],
        ];
    }
}