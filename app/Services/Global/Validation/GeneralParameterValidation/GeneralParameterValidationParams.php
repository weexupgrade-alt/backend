<?php

namespace App\Services\Global\Validation\GeneralParameterValidation;

use App\Helper;
use App\Rules\ERPSupportedValidation;

class GeneralParameterValidationParams
{
    // 记录一些参数通用的验证规则，
    // 以下函数在改动之前，查看调用的地方，此处的验证是通用性质的验证
    // -------------------------------------------------------

    // 验证 tracking_no 参数通用规则
    public static array $validateTrackingNo = [
        'rule' => [
            'tracking_no' => 'nullable|regex:/^[a-zA-Z0-9]+$/',
        ],
        'message' => [
            'tracking_no.regex' => Helper::trans('general-parameter-validation.validate-tracking-no.tracking-number-format'),
        ]
    ];

    public static array $validateTrackingNoBig = [
        'rule' => [
            'queryTrackingNo' => 'nullable|regex:/^[a-zA-Z0-9]+$/',
        ],
        'message' => [
            'queryTrackingNo.regex' => Helper::trans('general-parameter-validation.validate-tracking-no.tracking-number-format'),
        ]
    ];

    // 验证 tracking_number 参数通用规则
    public static array $validateTrackingNumber = [
        'rule' => [
            'tracking_number' => 'nullable|regex:/^[a-zA-Z0-9]+$/',
        ],
        'message' => [
            'tracking_number.regex' => Helper::trans('general-parameter-validation.validate-tracking-no.tracking-number-format'),
        ]
    ];

    // 验证warehouse_id 参数通用规则
    public static array $validateWarehouseId = [
        'rule' => [
            'warehouse_id' => 'nullable|integer|min:1',
        ],
    ];

    // 验证warehouseId 参数通用规则
    public static array $validateWarehouseIdBig = [
        'rule' => [
            'warehouseId' => 'nullable|integer|min:1',
        ],
        'message' => [
            'warehouseId.required' => Helper::trans('general-parameter-validation.validate-warehouse-id-big.required'),
            'warehouseId.integer'  => Helper::trans('general-parameter-validation.validate-warehouse-id-big.format-error'),
            'warehouseId.min'      => Helper::trans('general-parameter-validation.validate-warehouse-id-big.format-error'),
        ]
    ];

    // 验证admin_user_id 参数通用规则
    public static array $validateAdminUserId = [
        'rule' => [
            'admin_user_id' => 'nullable|integer|min:1',
        ],
    ];

    // 验证user_id 参数通用规则
    public static array $validateUserId = [
        'rule' => [
            'user_id' => 'nullable|integer|min:80000|max:90000',
        ],
    ];

    public static array $validateQueryUserIdBig = [
        'rule' => [
            'queryUserId' => 'nullable|integer|min:80000|max:90000',
        ],
    ];

    // 验证userId 参数通用规则
    public static array $validateUserIdBig = [
        'rule' => [
            'userId' => 'nullable|integer|min:80000|max:90000',
        ],
    ];
    public static array $validateUserIdsBig = [
        'rule' => [
            'userIds' => 'nullable|integer|min:80000|max:90000',
        ],
    ];

    // 验证前端传递过来的 boolean相关的规则
    public static array $validateBoolean = [
        'true',
        'false',
        1,
        0,
        \true,
        \false,
    ];

    /**
     * @return array[]
     * 验证erpName参数通用规则
     */
    public static function validateErpName(): array
    {
        return [
            'erpName' => ['required', 'string', new ERPSupportedValidation()],
        ];
    }

    public static array $validateErpNameMessage = [
        'erpName.required' => Helper::trans('general-parameter-validation.validate-erp-name.required'),
        'erpName.string'   => Helper::trans('general-parameter-validation.validate-erp-name.string'),
    ];

    /**
     * @return array[]
     * 验证Limit参数通用规则
     */
    public static function validateLimit(): array
    {
        return [
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
    public static array $validateLimitMessage = [
        'limit.integer' => Helper::trans('general-parameter-validation.validate-limit.integer'),
        'limit.min'     => Helper::trans('general-parameter-validation.validate-limit.min'),
        'limit.max'     => Helper::trans('general-parameter-validation.validate-limit.max'),
    ];
    // ------------通用验证函数---------

    /**
     * 关于前端传递过来的时间相关的验证函数
     * 验证规则一： 字符串之前要有 ' - ' 分割符
     * 验证规则二： 开始时间 和 结束时间格式要一致，要么都为时间戳，要么都为正常日期格式
     * 验证规则三： 验证规则二通过的情况下，通过一个正则验证，验证通过则没问题
     * @param $attribute
     * @param $value
     * @param $fail
     */
    public static function validateDateRange($attribute, $value, $fail)
    {
        // 看下$value 里面是否有 '-' 这个符号
        if (!str_contains($value, ' - ')) {
            return $fail(Helper::trans('validation.date-range-format-error'));
        }

        list($startDate, $endDate) = explode(' - ', $value);

        $startNumeric = is_numeric($startDate);
        $endNumeric = is_numeric($endDate);

        if ($startNumeric !== $endNumeric) {
            return $fail(Helper::trans('validation.date-format-error'));
        }

        $pattern = '/^(\d{4}-\d{2}-\d{2})\s-\s(\d{4}-\d{2}-\d{2})$/';

        // 验证开始时间和结束时间是否匹配正则表达式
        if (!preg_match($pattern, $value)) {
            return $fail(Helper::trans('validation.date-format-error'));
        }
    }

    /**
     * @param $value
     *
     * 对于系统内的id进行通用性验证，
     * 系统内现在是有两种id同时存在的：
     * 一种是自增的id，通过查询所有表的记录，自增这块的id没有超过百万到达千万的量级
     * 一种是雪花id，固定18位
     * 这里是要有两种情况的判断，一种是7位数以内的id 合法，如果超过7位数，那么必须为18位的id
     */
    public static function validateSnowflakeId($value): bool
    {
        // 首先id 肯定是大于1的，不可能是负数
        if ($value < 1) {
            return false;
        }
        // id 要么是 7位以内，要么只能是 18位 或者 19位
        if (strlen($value) > 7 && strlen($value) !== 18 && strlen($value) !== 19) {
            return false;
        }
        return true;
    }
}
