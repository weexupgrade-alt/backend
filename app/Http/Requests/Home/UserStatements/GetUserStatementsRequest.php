<?php

namespace App\Http\Requests\Home\UserStatements;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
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
            'queryDateRange' => 'regex:/(\d+) - (\d+)/',
            'currency' => [
                Rule::in(Warehouse::getCurrencyList())
            ],
        ];
    }
}
