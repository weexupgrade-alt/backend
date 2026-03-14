<?php

namespace App\Http\Requests\Admin\FinancialTransactionsController;

use App\Http\Requests\Request;

class RejectRequest extends Request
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
