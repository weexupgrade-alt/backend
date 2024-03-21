<?php

namespace App\Http\Requests\Admin\ShippingChannelsController;

use Illuminate\Foundation\Http\FormRequest;

class BatchQueryWarehouseChannelsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'warehouse_id' => [
                'nullable',
                'string',
            ],
        ];
    }
}
