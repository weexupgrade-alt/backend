<?php

namespace App\Http\Requests\Tiktok;

use App\Helper;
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
            'shop_id.required' => Helper::trans('bind-list.messages.shop-id-required'),
        ];
    }
}
