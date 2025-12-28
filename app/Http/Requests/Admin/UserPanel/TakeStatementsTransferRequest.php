<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TakeStatementsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'user_id' => [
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
                'date_format:Y-m-d H:i:s',
            ],
            'created_to' => [
                'date_format:Y-m-d H:i:s',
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
            'currency' => [
                Rule::in(Warehouse::getCurrencyList())
            ],
            'operation_type' => [
                Rule::in(["system", "user"]),
            ],
        ];
    }
}
