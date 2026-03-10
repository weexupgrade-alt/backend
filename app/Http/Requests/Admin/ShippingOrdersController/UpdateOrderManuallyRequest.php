<?php

namespace App\Http\Requests\Admin\ShippingOrdersController;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class UpdateOrderManuallyRequest extends Request
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                new SnowflakeId('id'),
                'bail',
            ],
            'updateType' => [
                'required',
                'string',
            ],
            'orderType' => [
                'nullable',
                'string',
            ],
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
