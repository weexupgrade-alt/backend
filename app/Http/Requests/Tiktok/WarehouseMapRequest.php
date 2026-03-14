<?php

namespace App\Http\Requests\Tiktok;

use App\Helper;
use App\Http\Requests\Request;

class WarehouseMapRequest extends Request
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        return [
            'shop_id' => 'required|string'
        ];
    }

    /**
     * 自定义验证消息
     */
    public function messages(): array
    {
        return [
            'shop_id.required' => Helper::trans('warehouse-map.messages.shop-id-required'),
            'shop_id.string' => Helper::trans('warehouse-map.messages.shop-id-string'),
        ];
    }
}
