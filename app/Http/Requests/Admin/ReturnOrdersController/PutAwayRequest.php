<?php

namespace App\Http\Requests\Admin\ReturnOrdersController;

use Illuminate\Foundation\Http\FormRequest;

class PutAwayRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'queryOrderId1' => [
                'required',
                'string'
            ],
            'queryOrderId2' => [
                'nullable',
                'string'
            ],
            'commit' => [
                'nullable',
                'string'
            ],
        ];
        return $rules;
    }
}
