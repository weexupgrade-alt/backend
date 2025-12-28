<?php

namespace App\Http\Requests\Admin\FinancialTransactionsController;

use Illuminate\Foundation\Http\FormRequest;

class RejectRequest extends FormRequest
{
    public function rules()
    {
        return [
            'review_reason' => [
                'required',
                'string',
                'max:255'
            ],
        ];
    }
}
