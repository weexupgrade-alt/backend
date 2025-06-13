<?php

namespace Tests\Feature\Admin;

use App\Models\AppCodeLogin;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class MobileControllerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }
    /**
     * 获取移动端最新版本
     * @group Mobile
     */
    public function testGetLatestVersionSuccess()
    {
        // 获取配置的移动端最新版本的版本号和下载地址
        $data = config('mobile.releases.latest');
        $this->get(route('mobile.get-latest-version'))
        ->assertStatus(200)
        ->assertJson([
            'data' => $data,
            'code' => 200,
            // @codingStandardsIgnoreLine
            'message' => '操作成功',
        ]);
    }
    /**
     * 测试获取登录code
     */
    public function testGetLoginCode()
    {
        $code = $this->adminSignIn()->get(route('admin.mobile.get-login-code'))
        ->assertStatus(200)
        ->json('data.code');
        $appLogin = AppCodeLogin::getQueryFromCode($code)->first();
        $this->assertNull($appLogin->used_at);
        $this->assertEquals(1, $appLogin->admin_id);
        $this->assertTrue(Carbon::now()->isBefore($appLogin->expires_at));
    }
    /**
     * 测试通过code登录
     */
    public function testLoginWithCode()
    {
        $appLogin = factory(AppCodeLogin::class)->create();
        $data = [
            'code' => $appLogin->code,
            'time' => time(),
        ];
        $data['signature'] = hash_hmac(config('mobile.encryption.algo'), $data['code'] . $data['time'] . 'PDA', config('mobile.encryption.key'));
        $resp = $this->postJson(route('mobile.login-with-code'), $data, ['Zipto-Source' => 'PDA'])
        ->assertStatus(200)
        ->assertJsonStructure([
            'access_token',
            'user',
            'token_type',
            'expires_in',
        ])->json();
        $this->assertNotNull($resp['access_token']);
        $this->assertNotNull($appLogin->refresh()->used_at);
        $this->assertLessThanOrEqual(now()->addMinutes(30)->timestamp, $resp['expires_in']);
    }
    /**
     * 测试通过code登录失败
     */
    public function testLoginWithCodeFail()
    {
        $appLogin = factory(AppCodeLogin::class)->create();
        $appLogin->used_at = Carbon::now();
        $appLogin->save();
        $data = [
            'code' => $appLogin->code,
            'time' => time(),
        ];
        $this->postJson(route('mobile.login-with-code'), $data, ['Zipto-Source' => 'PDA'])
        ->assertStatus(422)
        ->assertSee('\u7b7e\u540d\u9a8c\u8bc1\u5931\u8d25'); //签名验证失败

        $data['signature'] = hash_hmac(config('mobile.encryption.algo'), $data['code'] . $data['time'] . 'PDA', config('mobile.encryption.key'));
        $this->postJson(route('mobile.login-with-code'), $data)
        ->assertStatus(422)
        ->assertSee('\u7b7e\u540d\u9a8c\u8bc1\u5931\u8d25'); //签名验证失败

        $data['signature'] = hash_hmac(config('mobile.encryption.algo'), $data['code'] . $data['time'] . 'PDA', config('mobile.encryption.key'));
        $this->postJson(route('mobile.login-with-code'), $data, ['Zipto-Source' => 'PDA'])
        ->assertStatus(422)
        ->assertSee('u65e0\u6548\u7684Code'); //无效的Code
    }
}
