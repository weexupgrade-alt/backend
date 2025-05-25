<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2019/1/20
 * Time: 9:04 AM
 */

return [
//    'accesskey_id' => 'LTAIqnsUzwdas5c0',
//    'access_key_secret' => 'iEI3UzdfPgZMOufouDexEFgZE09Mib',
//    'sign_name' => '至美通',
    // 2025.04.16 国内短信使用新的配置文件
    'accesskey_id' => 'LTAI5t5sRLnCMWBn1wkJhhAn',
    'access_key_secret' => 'pmZ4qD8rnzlTqqMrcDXnC6uTRkqN8e',
    'sign_name' => '至美通供应链管理',
    'international_accesskey_id' => 'LTAI5tH8bSCSs9zjvcYZWuiQ',
    'international_access_key_secret' => 'm7BfjDfJfO4sIrMqhhMB6EcFzfOOSx',
    'international_sign_name' => 'Zipto',
    'templates' => [
        'register_code' => [ // 注册验证码
//            'template_code' => 'SMS_8350928',
            'template_code' => 'SMS_483590002',
            'international_template_code' => '【%s】Verification code %s, you are registering to become a %s user, thank you for your support!',
        ],
        'info_change_code' => [ // 修改信息验证码
//            'template_code' => 'SMS_8350925',
            'template_code' => 'SMS_483230553',
            'international_template_code' => '【%s】Verification code %s, you are trying to change the important information of %s, please keep your account information properly.',
        ],
        'pwd_change_code' => [ // 修改密码验证码
//            'template_code' => 'SMS_8350926',
            'template_code' => 'SMS_483250550',
            'international_template_code' => '【%s】Verification code %s, You are trying to modify the password %s, please keep your account information properly.',
        ],
    ],

];
