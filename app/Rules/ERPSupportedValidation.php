<?php

namespace App\Rules;

use App\Helper;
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
        return Helper::trans('erp-supported-validation.message.unsupported-erp', ['userId' => auth()->id()]);
    }
}
