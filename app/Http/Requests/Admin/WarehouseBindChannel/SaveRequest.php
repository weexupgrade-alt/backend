<?php

namespace App\Http\Requests\Admin\WarehouseBindChannel;

use Illuminate\Foundation\Http\FormRequest;

class SaveRequest extends FormRequest
{
    public function rules()
    {
        return [
            'warehouse_id' => [
                'required',
                'integer',
                'min:1',
            ],
            'channels' => [
                'required',
                'array'
            ],
            'channels.*.key' => [
                'required',
                'string'
            ],
            'channels.*.is_support_outbound_create' => [
                'required',
                'boolean'
            ],
            'channels.*.is_support_return_create' => [
                'required',
                'boolean'
            ],
        ];
    }
}
