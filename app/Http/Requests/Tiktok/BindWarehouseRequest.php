<?php

namespace App\Http\Requests\Tiktok;

use App\Helper;
use Illuminate\Foundation\Http\FormRequest;

class BindWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'shop_id' => 'required|string',
            'warehouse_map' => 'required|array',

        ];
    }

    public function messages(): array
    {
        return [
            'shop_id.required' => Helper::trans('bind-warehouse.messages.shop-id-required'),
            'warehouse_map.required' => Helper::trans('bind-warehouse.messages.warehouse-map-required')
        ];
    }
}
