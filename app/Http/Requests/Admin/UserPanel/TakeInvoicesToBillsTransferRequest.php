<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;

class TakeInvoicesToBillsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'user_id' => [
                'required',
                'numeric',
                'min:80000',
            ],
            'has_paid' => [
                'required',
            ],
            'period_started_at' => [
                'date',
            ],
            'period_ended_at' => [
                'date',
            ],
            'billed_started_at' => [
                'date',
            ],
            'billed_ended_at' => [
                'date',
            ],
            'page' => [
                'numeric',
            ],
            'per_page' => [
                'numeric'
            ],
        ];
    }
}
