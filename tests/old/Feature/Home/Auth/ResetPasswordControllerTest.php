<?php

namespace Tests\Feature\Home\Auth;

use App\SmsCode;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\MockData;

/**
 *
 */
class ResetPasswordControllerTest extends FeatureTestCase
{
    use WithFaker;
    use MockData;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

    public function testResetByMobile()
    {

        // 1. 用户名或ID填写错误, 填成了手机号，应当返回异常
        $response = $this->postJson(route('password.reset-by-mobile'), [
            'mobile' => $this->user->mobile,
            'mobile_country_code' => $this->user->mobile_country_code,
            'mobileCode' => '123456',
            'userIdentifier' => 13888888888,
            'password' => 'passwordA1!',
            'password_confirmation' => 'passwordA1!',
        ]);
        $response->assertStatus(400);
        $response->assertJson([
            'code' => 400,
            'message' => '用户名或ID填写错误',
        ]);

        // 2. 密码强度不够，应当返回异常
        $response = $this->postJson(route('password.reset-by-mobile'), [
            'mobile' => $this->user->mobile,
            'mobile_country_code' => $this->user->mobile_country_code,
            'mobileCode' => '123456',
            'userIdentifier' => $this->user->id,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);
        $response->assertStatus(400);
        $response->assertJson([
            'code' => 400,
            'message' => '密码必须包含大小写字母、数字、特殊字符，最少8位，最多32位',
        ]);

        // 3. 修改成功
        // 先创建一条验证码
        factory(SmsCode::class)->create([
            'mobile_country_code' => $this->user->mobile_country_code,
            'phone' => $this->user->mobile,
            'code' => '123456',
        ]);
        $response = $this->postJson(route('password.reset-by-mobile'), [
            'mobile' => $this->user->mobile,
            'mobile_country_code' => $this->user->mobile_country_code,
            'mobileCode' => '123456',
            'userIdentifier' => $this->user->id,
            'password' => 'passwordA1!',
            'password_confirmation' => 'passwordA1!',
        ]);
        $response->assertStatus(200);
        $response->assertJson([
            'message' => '操作成功',
        ]);
    }
}
