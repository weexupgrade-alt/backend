<?php

/**
 * 用户相关测试
 * @author wuhuaji
 * @since 2021-12-16
 */

namespace Tests\Feature\User;


use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\ZiptoTestCase;

class UserTest extends ZiptoTestCase
{
    use RefreshDatabase;

    /**
     * 测试用户注册并同步到用户面板
     */
    public function testUserRegister()
    {
        $user = [
            "mobile_country_code" => 86,
            "username" => "jih1uawu" . rand(),
            "password" => "jihuawu",
            "password_confirmation" => "jihuawu",
            "name" => "wu",
            "email" => "jihua1wu" . rand() . "@qq.com",
            "phone" => "15571701171",
            "mobile" => "15571701171",
            "sms_code" => "123456",
            "address" => "13542"
        ];
        $response = $this->postJson("/register", $user);

        //判断同步到 user_panel 是否成功
        $response->assertStatus(200)->assertJsonPath("user.username", $user['username']);
        $responseUser = json_decode($response->content(), true);
        $userId = $responseUser['user']['id'];
        $userFromPanel = app("user_panel")->getUser($userId);
        assert($userFromPanel['id'] == $userId);

    }
}
