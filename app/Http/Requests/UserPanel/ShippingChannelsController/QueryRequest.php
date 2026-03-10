<?php

namespace App\Http\Requests\UserPanel\ShippingChannelsController;

use App\Http\Requests\Request;

class QueryRequest extends Request
{
    public function rules(): array
    {
        return [
            'shipping_channel_key' => [
                'required',
                'string',
                'max:255',
            ],
            'warehouse_id' => [
                'required',
                'numeric',
                'min:0'
            ],
            'user_id' => [
                'required',
                'numeric',
                'min:80000',
            ]
        ];
    }
}
