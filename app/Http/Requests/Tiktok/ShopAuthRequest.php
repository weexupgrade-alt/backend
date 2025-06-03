<?php

namespace App\Http\Requests\Tiktok;

use App\Helper;
use Illuminate\Foundation\Http\FormRequest;

class ShopAuthRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        return [
            'code' => 'required|string'
        ];
    }

    /**
     * 自定义验证消息
     */
    public function messages(): array
    {
        return [
            'code.required' => Helper::trans('shop-auth.messages.code-required'),
            'code.string' => Helper::trans('shop-auth.messages.code-string'),
        ];
    }
}
