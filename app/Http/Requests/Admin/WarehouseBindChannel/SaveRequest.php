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
            'channels.*' => [
                'required',
                'string'
            ],
        ];
    }
}
