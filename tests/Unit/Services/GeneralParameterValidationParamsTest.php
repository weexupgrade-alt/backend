<?php

namespace Tests\Unit\Services;

use Tests\TestCase;

class GeneralParameterValidationParamsTest extends TestCase
{
    public static function validateRangeDateErrorCondition(): array
    {
        return [
            '123123' => '日期范围格式错误',
            '2023-01-01 - asdasd' => '日期格式错误',
            time() . ' - 2023-01-02' => '日期格式错误',
        ];
    }

    public static function validateRangeDateSuccessCondition(): string
    {
        return '2023-01-01 - 2023-01-02';
    }
}
