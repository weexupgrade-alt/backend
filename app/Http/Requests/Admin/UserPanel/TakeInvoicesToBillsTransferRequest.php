<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TakeInvoicesToBillsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'user_id' => [
                'numeric',
                'min:80000',
            ],
            'has_paid' => [
                'string',
            ],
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
            'page' => [
                'numeric',
            ],
            'per_page' => [
                'numeric'
            ],
            'currency' => [
                'string',
                Rule::in(Warehouse::getCurrencyList())
            ]
        ];
    }
}
