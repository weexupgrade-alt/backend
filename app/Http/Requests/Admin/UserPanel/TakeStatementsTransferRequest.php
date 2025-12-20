<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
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
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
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
        ];
    }
}
