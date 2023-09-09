<?php

namespace App\Http\Requests\Home\WarehouseEntries;

use App\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShelvesStorageInfoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id_and_count' => [
                'required',
                'array',
            ],
            'warehouse_area' => [
                Rule::in(Warehouse::getAreaList()),
            ],
        ];
    }
}