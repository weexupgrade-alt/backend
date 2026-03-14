<?php

namespace App\Http\Requests\Admin\WarehouseAddressController;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class EditRequest extends Request
{
    public function rules(): array
    {
        return [
            'warehouse_address' => [
                'required',
                'integer',
                'min:1',
                'bail',
            ]
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'warehouse_address' => $this->route('warehouse_address'),
        ]);
    }
}
