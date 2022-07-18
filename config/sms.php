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
    'sign_name' => '至美通',
    'templates' => [
        'register_code' => [ // 注册验证码
            'template_code' => 'SMS_8350928',
            'international_template_code' => 'SMS_166775586',
        ],
        'info_change_code' => [ // 修改信息验证码
            'template_code' => 'SMS_8350925',
            'international_template_code' => 'SMS_166775586',
        ],
        'pwd_change_code' => [ // 修改密码验证码
            'template_code' => 'SMS_8350926',
            'international_template_code' => 'SMS_166775586',
        ],
    ],

];
