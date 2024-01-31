<?php

namespace App\Services\GeneralParameterValidation;

use Carbon\Carbon;

class GeneralParameterValidationParams
{
    // 记录一些参数通用的验证规则，
    // 以下函数在改动之前，查看调用的地方，此处的验证是通用性质的验证
    public static array $validateTrackingNo = [
        'rule' => [
            'tracking_no' => 'nullable|regex:/^[a-zA-Z0-9]+$/',
        ],
        'message' => [
            'tracking_no.regex' => '跟踪号只能是数字或字母的组合',
        ]
    ];

    public static array $validateTrackingNumber = [
        'rule' => [
            'tracking_number' => 'nullable|regex:/^[a-zA-Z0-9]+$/',
        ],
        'message' => [
            'tracking_number.regex' => '跟踪号只能是数字或字母的组合',
        ]
    ];

    public static array $validateWarehouseId = [
        'rule' => [
            'warehouse_id' => 'numeric|min:1',
        ],
    ];

    public static array $validateWarehouseIdBig = [
        'rule' => [
            'warehouseId' => 'numeric|min:1',
        ],
    ];

    // ------------通用验证函数---------

    /**
     * 验证规则一： 字符串之前要有 ' - ' 分割符
     * 验证规则二： 日期范围要能够解析为 Carbon 对象
     * 验证规则三： 验证规则二不通过的情况下，尝试解析为时间戳
     * @param $attribute
     * @param $value
     * @param $fail
     */
    public static function validateDateRange($attribute, $value, $fail)
    {
        // 看下$value 里面是否有 '-' 这个符号
        if (!str_contains($value, ' - ')) {
            return $fail('日期范围格式错误');
        }

        list($startDate, $endDate) = explode(' - ', $value);
        try {
            // 尝试解析日期
            Carbon::parse($startDate);
            Carbon::parse($endDate);
        } catch (\Exception) {
            // 尝试解析时间戳
            if (!is_numeric($startDate) || !is_numeric($endDate)) {
                return $fail('日期格式错误');
            }
            if (strlen($startDate) != 10 || strlen($endDate) != 10) {
                return $fail('日期格式错误');
            }
        }
    }
}
