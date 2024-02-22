<?php

namespace App\Http\Requests\Admin\WarehouseBindChannel;

use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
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
