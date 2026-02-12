<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Mobile\MobileAppController;
use App\Models\AppCodeLogin;
use App\Setting;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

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
    /**
     * 测试更新版本号
     */
    public function testUpdateAppVersion()
    {
        $new = '9.99.999.9999';
        $old ='1.22.333.4444';
        Setting::set(MobileAppController::APP_VERSION_KEY,$old);
        $body = ['action'=>'published','release' => ['tag_name' => $new]];
        $secret = config('mobile.webhook.secret');
        // 无鉴权
        $this->postJson(route('mobile.github-release'),$body)
        ->assertStatus(200)
        ->assertJson([
            'version' => $old
        ]);
        // 鉴权失败
        $this->postJson(route('mobile.github-release'),$body,['X-Hub-Signature-256'=> '123'])
        ->assertStatus(200)
        ->assertJson([
            'version' => $old
        ]);
        // 版本号老
        $body = ['action'=>'published','release' => ['tag_name' =>'1.11.999']];
        $signature = 'sha256=' . hash_hmac('sha256', json_encode($body), $secret);
        $this->postJson(route('mobile.github-release'),$body,['X-Hub-Signature-256'=> $signature])
        ->assertStatus(200)
        ->assertJson([
            'version' => $old
        ]);
        // action 缺失
        $body = ['release' => ['tag_name' => $new]];
        $signature = 'sha256=' . hash_hmac('sha256', json_encode($body), $secret);
        $this->postJson(route('mobile.github-release'),$body,['X-Hub-Signature-256'=> $signature])
        ->assertStatus(200)
        ->assertJson([
            'version' => $old
        ]);
        // 更新成功
        $body = ['action'=>'published','release' => ['tag_name' => $new]];
        $signature = 'sha256=' . hash_hmac('sha256', json_encode($body), $secret);
        $this->postJson(route('mobile.github-release'),$body,['X-Hub-Signature-256'=> $signature])
        ->assertStatus(200)
        ->assertJson([
            'version' => $new
        ]);
    }
    /**
     * 测试PDA带版本号访问
     */
    public function testAppVersionRequest()
    {
        $currentVersion = '1.22.333.4444';
        Setting::set(MobileAppController::APP_VERSION_KEY,$currentVersion);

        // 不带版本号
        $this->adminSignIn()->get(route('admin.me'), ['Zipto-Source' => 'PDA'])
        ->assertStatus(499);
        $this->adminSignIn()->post(route('admin.hybrid-picking.resort-scan-barcode'), [], ['Zipto-Source' => 'PDA'])
        ->assertStatus(499);
        // 版本过低
        $this->adminSignIn()->get(route('admin.me'), ['Zipto-Source' => 'PDA','App-Version' => '1.22.333.4443'])
        ->assertStatus(499);
        // 正常访问
        $this->adminSignIn()->get(route('admin.me'), ['Zipto-Source' => 'PDA','App-Version' => $currentVersion])
        ->assertStatus(200);
    }

}
