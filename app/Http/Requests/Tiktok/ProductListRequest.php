<?php

namespace App\Http\Requests\Tiktok;

use Illuminate\Foundation\Http\FormRequest;

class ProductListRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        return [
            'shop_id' => 'required|string',
            'next_page_token' => 'nullable|string'
        ];
    }

    /**
     * 自定义验证消息
     */
    public function messages(): array
    {
        return [
            'shop_id.required' => '店铺ID不能为空',
            'next_page_token.string' => '分页令牌格式不正确'
        ];
    }
}
