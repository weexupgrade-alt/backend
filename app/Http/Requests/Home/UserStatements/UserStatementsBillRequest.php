<?php

namespace App\Http\Requests\Home\UserStatements;

use App\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserStatementsBillRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'period_started_at' => [
                'date_format:Y-m-d',
            ],
            'period_ended_at' => [
                'date_format:Y-m-d',
            ],
            'billed_started_at' => [
                'date_format:Y-m-d',
            ],
            'billed_ended_at' => [
                'date_format:Y-m-d',
            ],
            'currency' => [
                Rule::in(Warehouse::getCurrencyList())
            ],
        ];
    }
}
