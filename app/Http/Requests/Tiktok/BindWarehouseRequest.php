<?php

namespace App\Http\Requests\Tiktok;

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
            'shop_id.required' => '店铺ID不能为空',
            'warehouse_map.required' => '仓库绑定关系不能为空'
        ];
    }
}
