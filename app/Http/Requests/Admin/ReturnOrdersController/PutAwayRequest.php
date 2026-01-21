<?php

namespace App\Http\Requests\Admin\ReturnOrdersController;

use App\Http\Requests\Request;

class PutAwayRequest extends Request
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
