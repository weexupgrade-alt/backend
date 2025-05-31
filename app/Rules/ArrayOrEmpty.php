<?php

namespace App\Rules;

use App\Helper;
use Illuminate\Contracts\Validation\Rule;

class ArrayOrEmpty implements Rule
{
    private $attribute;
    private $value;
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($attribute, $value)
    {
        $this->attribute = $attribute;
        $this->value = $value;
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        // 验证 $value 是一个数组或者是一个空数组
        return is_array($this->value) || $value === [];
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return Helper::trans('array-or-empty.message.must-be-array-or-empty', [
            'attribute' => $this->attribute
        ]);
    }
}
