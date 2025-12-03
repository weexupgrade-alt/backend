<?php

namespace Tests\old\Unit\Services;

use Tests\old\TestCase;

class GeneralParameterValidationParamsTest extends TestCase
{
    // -------------- 验证日期范围相关的验证数据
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

    // --------------验证 user_id or  userId or queryUserId 相关的验证数据
    public static function validateQueryUserIdError(): array
    {
        return [
            'asd' => '客户ID 必须是个整数',
            '-1' => '客户ID 的最小长度为 80000 位',
        ];
    }

    public static function validateQueryUserIdSuccess(): array
    {
        return [
            80000,
        ];
    }

    // -------------- 验证 warehouse_id or warehouseId 相关的验证数据
    public static function validateWarehouseIdError(): array
    {
        return [
            'asd' => 'warehouse id 必须是个整数',
            '-1' => 'warehouse id 的最小长度为 1 位',
        ];
    }

    public static function validateWarehouseIdSuccess(): array
    {
        return [
            1,
        ];
    }

    //  ------------------ 验证 123,123 int类型拼接string相关的验证数据
    public static function validateIntegerArrayError(): array
    {
        return [
            'asd' => ' 参数不合法。',
            '123,asd' => ' 参数不合法。',
            'asd,123' => ' 参数不合法。',
            '123456789,123' => ' 参数不合法。',
        ];
    }

    public static function validateIntegerArraySuccess(): array
    {
        return [
            '123',
            '123,234',
        ];
    }

    // -------------- 验证系统内的id， 是否合法
    public static function validateSnowflakeIdError(): array
    {
        return [
            '-1' => ' 参数不合法。',
            '100000000' => ' 参数不合法。',
            '10000000000000000' => ' 参数不合法。',
        ];
    }
}
