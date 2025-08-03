<?php

namespace Tests\Feature\Admin;

use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class AccountControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    /**
     * @test
     * @group feature/unitMBC 뉴스 이덕영입니다.-demo
     * 测试管理员成功修改密码
     */
    public function testAdminSuccessChangePassword()
    {
        $this->seed(AdminUserSeeder::class);
        $response = $this->adminSignIn()->patch('admin/change-password', [
            'oldPassword' => 'password',
            'password' => 'new123@Password',
            'password_confirmation' => 'new123@Password',
        ]);
        $response->assertStatus(200)->assertJson([
            'code' => 200
        ]);
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试管理员修改密码失败 新密码格式错误
     */
    public function testFailNewPasswordFormatErrorChangePassword()
    {
        $this->seed(AdminUserSeeder::class);
        $passwords = [
            '123456',
            '123abc',
            '123Abc',
            'abcdef',
            'abc123',
            '@12345',
            '123@45',
            '123aA@',
            '123456789',
            '123456abc',
            '123456@@@',
            'abcdefghi',
            'abcdefg@@',
            '012345678901234567890123456789123',        //不符合规则位数也超32位
            'abc@2345678901234567890123456789123',      //符合规则位数超32位
        ];
        foreach ($passwords as $p) {
            $response = $this->adminSignIn()->patch('admin/change-password', [
                'oldPassword' => 'password',
                'password' => $p,
                'password_confirmation' => $p,
            ]);
            $response->assertStatus(400)->assertJson([
                'code' => 400
            ]);
        }

        //密码和确认密码不相同
        $password = 'new123@Password';
        $response = $this->adminSignIn()->patch('admin/change-password', [
            'oldPassword' => 'password',
            'password' => $password,
            'password_confirmation' => $password . 'abd',
        ]);
        $response->assertStatus(400)->assertJson([
            'code' => 400
        ]);
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试管理员修改密码失败 旧密码不正确
     */
    public function testFailOdsPasswordErrorChangePassword()
    {
        $this->seed(AdminUserSeeder::class);
        $response = $this->adminSignIn()->patch('admin/change-password', [
            'oldPassword' => 'password123',
            'password' => 'new123@Password',
            'password_confirmation' => 'new123@Password',
        ]);
        $response->assertStatus(400)->assertJson([
            'code' => 400
        ]);
    }
}
