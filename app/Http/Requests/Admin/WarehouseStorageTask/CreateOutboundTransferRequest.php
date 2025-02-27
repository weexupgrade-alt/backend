<?php

namespace App\Http\Requests\Admin\WarehouseStorageTask;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class CreateOutboundTransferRequest extends FormRequest
{
    public function rules()
    {
        return [
            'order_id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('id'),
            ],
            'item_id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('id'),
            ]
        ];
    }
}
