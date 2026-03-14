<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Http\Requests\Request;

class RestDiscountsTransferRequest extends Request
{
    public function rules(): array
    {
        return [
            'discount_id' => [
                'required',
                'numeric',
            ],
            'key' => [
                'string',
            ],
        ];
    }
}
