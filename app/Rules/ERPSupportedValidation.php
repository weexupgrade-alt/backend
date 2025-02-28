<?php

namespace App\Rules;

use App\User;
use Illuminate\Contracts\Validation\Rule;

class ERPSupportedValidation implements Rule
{
    public function passes($attribute, $value): bool
    {
        // 调用 User 模型中的静态方法判断 ERP 是否支持
        // 获取 userId
        $userId = auth()->id();
        return User::isUserERP($userId, $value);
    }

    public function message(): string
    {
        return '不支持的ERP, 请联系客服';
    }
}
