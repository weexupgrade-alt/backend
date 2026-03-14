<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\Http\Requests\Request;

class ChangeShippingChannelRequest extends Request
{
    public function rules(): array
    {
        $rules = [
            'orderId' => [
                'nullable',
                'string',
            ],
            'commit' => [
                'nullable',
                'string',
            ],
        ];
        return $rules;
    }
}
