<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use Illuminate\Foundation\Http\FormRequest;

class ContainerRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'storage_area' => [
                'required',
                'string',
            ],
            'container_id' => [
                'required',
                'numeric',
            ],
            'warehouse_id' => [
                'numeric'
            ],
        ];
    }
}
