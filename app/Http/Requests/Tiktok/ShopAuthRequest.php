<?php

namespace App\Http\Requests\Tiktok;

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
            'code.required' => '授权码不能为空',
            'code.string' => '授权码格式不正确',
        ];
    }
}
