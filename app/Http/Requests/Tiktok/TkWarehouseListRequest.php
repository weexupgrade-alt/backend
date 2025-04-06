<?php

namespace App\Http\Requests\Tiktok;

use Illuminate\Foundation\Http\FormRequest;

class TkWarehouseListRequest extends FormRequest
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
            'shop_id.required' => '店铺ID不能为空',
            'shop_id.string' => '店铺ID格式不正确',
        ];
    }
}
