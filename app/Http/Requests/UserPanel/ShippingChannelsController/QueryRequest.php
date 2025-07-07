<?php

namespace App\Http\Requests\UserPanel\ShippingChannelsController;

use Illuminate\Foundation\Http\FormRequest;

class QueryRequest extends FormRequest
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
