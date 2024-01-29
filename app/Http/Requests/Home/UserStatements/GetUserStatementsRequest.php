<?php

namespace App\Http\Requests\Home\UserStatements;

use App\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GetUserStatementsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'warehouseId' => [
                'numeric',
                "min:0",
            ],
            'statementId' => 'string|nullable',
            'orderId' => 'string|nullable',
            'direction' => [
                Rule::in(["in", "out"]),
            ],
            'queryDateRange' => 'regex:/\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} - \d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/',
            'currency' => [
                Rule::in(Warehouse::getCurrencyList())
            ],
        ];
    }
}
