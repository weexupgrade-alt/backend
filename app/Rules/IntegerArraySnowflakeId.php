<?php

namespace App\Rules;

use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Contracts\Validation\Rule;

/**
 * 判断一个参数是否是一个整数数组
 */
class IntegerArraySnowflakeId implements Rule
{
    private string $attribute;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($attribute)
    {
        $this->attribute = $attribute;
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

            // 验证id 合法性
            $validate = GeneralParameterValidationParams::validateSnowflakeId($element);
            if (!$validate) {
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
        return Helper::trans('integer-array-snowflake-id.message.invalid-parameter', [
            'attribute' => $this->attribute
        ]);
    }
}
