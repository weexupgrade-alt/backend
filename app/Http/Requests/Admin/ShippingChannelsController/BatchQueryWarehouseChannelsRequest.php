<?php

namespace App\Http\Requests\Admin\ShippingChannelsController;

use App\Rules\IntegerArraySnowflakeId;
use App\Http\Requests\Request;

class BatchQueryWarehouseChannelsRequest extends Request
{
    public function rules(): array
    {
        return [
            'warehouse_id' => [
                'nullable',
                'string',
                new IntegerArraySnowflakeId('warehouse_id'),
            ],
        ];
    }
}
