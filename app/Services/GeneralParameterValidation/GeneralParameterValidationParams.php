<?php

namespace App\Services\GeneralParameterValidation;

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
}
