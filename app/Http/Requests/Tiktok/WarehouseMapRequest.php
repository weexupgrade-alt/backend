<?php

namespace App\Http\Requests\Tiktok;

use App\Helper;
use Illuminate\Foundation\Http\FormRequest;

class WarehouseMapRequest extends FormRequest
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
