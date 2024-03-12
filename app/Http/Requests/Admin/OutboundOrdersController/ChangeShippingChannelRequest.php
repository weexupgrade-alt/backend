<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use Illuminate\Foundation\Http\FormRequest;

class ChangeShippingChannelRequest extends FormRequest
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
