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
                'date_format:Y-m-d H:i:s',
            ],
            'period_ended_at' => [
                'date_format:Y-m-d H:i:s',
            ],
            'billed_started_at' => [
                'date_format:Y-m-d H:i:s',
            ],
            'billed_ended_at' => [
                'date_format:Y-m-d H:i:s',
            ],
            'currency' => [
                Rule::in(Warehouse::getCurrencyList())
            ],
        ];
    }
}
