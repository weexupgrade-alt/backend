<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2019/1/20
 * Time: 9:04 AM
 */

return [
    'accesskey_id' => 'LTAIqnsUzwdas5c0',
    'access_key_secret' => 'iEI3UzdfPgZMOufouDexEFgZE09Mib',
    'international_accesskey_id' => 'LTAI5tH8bSCSs9zjvcYZWuiQ',
    'international_access_key_secret' => 'm7BfjDfJfO4sIrMqhhMB6EcFzfOOSx',
    'sign_name' => '至美通',
    'international_sign_name' => 'Zipto',
    'templates' => [
        'register_code' => [ // 注册验证码
            'template_code' => 'SMS_8350928',
            'international_template_code' => '【%s】Verification code %s, you are registering to become a %s user, thank you for your support!',
        ],
        'info_change_code' => [ // 修改信息验证码
            'template_code' => 'SMS_8350925',
            'international_template_code' => '【%s】Verification code %s, you are trying to change the important information of %s, please keep your account information properly.',
        ],
        'pwd_change_code' => [ // 修改密码验证码
            'template_code' => 'SMS_8350926',
            'international_template_code' => '【%s】Verification code %s, You are trying to modify the password %s, please keep your account information properly.',
        ],
    ],

];
