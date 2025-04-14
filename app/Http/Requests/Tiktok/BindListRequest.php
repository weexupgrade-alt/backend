<?php

namespace App\Http\Requests\Tiktok;

use Illuminate\Foundation\Http\FormRequest;

class BindListRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'shop_id' => 'required|string',
        ];
    }
    /**
     * 自定义验证消息
     */
    public function messages(): array
    {
        return [
            'shop_id.required' => '店铺ID不能为空',
        ];
    }
}
