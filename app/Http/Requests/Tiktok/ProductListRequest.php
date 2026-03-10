<?php

namespace App\Http\Requests\Tiktok;

use App\Helper;
use App\Http\Requests\Request;

class ProductListRequest extends Request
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
            'shop_id.required' => Helper::trans('product-list.messages.shop-id-required'),
            'next_page_token.string' => Helper::trans('product-list.messages.next-page-token-string')
        ];
    }
}
