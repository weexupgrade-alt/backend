<?php

namespace App\Http\Requests\Home\OnlineChargeController;

use Illuminate\Foundation\Http\FormRequest;

class SearchRequest extends FormRequest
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
