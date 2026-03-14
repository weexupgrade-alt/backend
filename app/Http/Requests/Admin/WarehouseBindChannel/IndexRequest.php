<?php

namespace App\Http\Requests\Admin\WarehouseBindChannel;

use App\Http\Requests\Request;

class IndexRequest extends Request
{
    public function rules()
    {
        return [
            'warehouse_id' => [
                'required',
                'integer',
                'min:1',
            ],
        ];
    }
}
