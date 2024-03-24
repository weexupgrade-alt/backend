<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

/**
 * 判断一个参数是否是一个整数数组
 */
class IntegerArray implements Rule
{
    private string $attribute;
    private int $max;
    private int $min;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($attribute, $min, $max)
    {
        $this->attribute = $attribute;
        $this->min = $min;
        $this->max = $max;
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
        $array = explode(',', $value);
        foreach ($array as $element) {
            if (!is_numeric($element) || intval($element) != $element) {
                return false;
            }
            if ($element < $this->min || $element > $this->max) {
                return false;
            }
        }
        return true;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return $this->attribute . '里所有的元素必须是整数。且须在' . $this->min . '和' . $this->max . '之间。';
    }
}
