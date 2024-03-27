<?php

namespace App\Http\Requests\Admin\WarehouseAddressController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class EditRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'warehouse_address' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('warehouse_address'),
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
