<?php

namespace App\Http\Requests\Admin\WarehouseBindChannel;

use App\Http\Requests\Request;

class SaveRequest extends Request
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
