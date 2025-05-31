<?php

namespace App\Rules;

use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Contracts\Validation\Rule;

/**
 * 对于系统内的id进行通用性验证，
 * 系统内现在是有两种id同时存在的：
 * 一种是自增的id，通过查询所有表的记录，自增这块的id没有超过百万到达千万的量级
 * 一种是雪花id，固定18位
 * 这里是要有两种情况的判断，一种是7位数以内的id 合法，如果超过7位数，那么必须为18位的id
 */
class SnowflakeId implements Rule
{
    private $attribute;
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
        return GeneralParameterValidationParams::validateSnowflakeId($value);
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return Helper::trans('snowflake-id.message.invalid-parameter', [
            'attribute' => $this->attribute
        ]);
    }
}
