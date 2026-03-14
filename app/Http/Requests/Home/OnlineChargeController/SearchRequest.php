<?php

namespace App\Http\Requests\Home\OnlineChargeController;

use App\Http\Requests\Request;

class SearchRequest extends Request
{
    public function rules(): array
    {
        return [
            'paymentId' => [
                'nullable',
                'alpha_dash'
            ],
        ];
    }
}
