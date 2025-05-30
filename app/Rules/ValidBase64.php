<?php

namespace App\Rules;

use App\Helper;
use Illuminate\Contracts\Validation\Rule;

class ValidBase64 implements Rule
{
    protected array $allowedExtensions;
    protected string $errorMessage;

    public function __construct(array $allowedExtensions = [], string $customMessage = '')
    {
        $this->allowedExtensions = array_map('strtolower', $allowedExtensions);
        $this->errorMessage = $customMessage;
    }

    public function passes($attribute, $value): bool
    {
        // 1. 必须是字符串，长度为4的倍数
        if (!is_string($value) || strlen($value) % 4 !== 0) {
            return false;
        }

        // 2. 正则验证字符合法性
        if (!preg_match('/^[A-Za-z0-9+\/=\r\n]+$/', $value)) {
            return false;
        }

        // 3. Base64 解码
        $decoded = base64_decode($value, true);
        if ($decoded === false) {
            return false;
        }

        // 4. 获取扩展名并判断是否符合预期
        $ext = strtolower(Helper::getBase64Extension($value));
        if (!empty($this->allowedExtensions) && !in_array($ext, $this->allowedExtensions)) {
            return false;
        }

        return true;
    }

    public function message(): string
    {
        return $this->errorMessage ?: Helper::trans('valid-base64.message.invalid-base64-format', [
            'attribute' => ':attribute'
        ]);
    }
}
