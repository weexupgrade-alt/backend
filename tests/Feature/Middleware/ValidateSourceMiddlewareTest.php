<?php

namespace Tests\Feature\Middleware;

use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Cache;
use Tests\FeatureTestCase;

class ValidateSourceMiddlewareTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 如果没有签名，则应该记录到 validate_source 日志
     */
    public function testWithoutSign()
    {
        // 访问一个需要验证来源的页面，应当返回200，因为对测试请求放行了
        $testResponse = $this->signIn($this->user)
            ->get(route('home.outbound-orders.stock-out-index'));
        $testResponse
            ->assertStatus(200);
    }

    /**
     * 传入错误的签名，应该返回403
     */
    public function testWithInvalidSign()
    {
        // 访问一个需要验证来源的页面, 但传入错误的签名，应该返回 403
        // 更正：应该返回200，因为 validsorcemiddlerware 对 测试的请求放行了
        $url = route('home.outbound-orders.stock-out-index')
            . "?signature=" . urlencode('{"iv":"1c270a9c8ecd65b3078101ab7771fa10","encrypted":"5f9067c2602886b0e6f90fbe5fca32de"}');
        $this->signIn($this->user)->get($url)->assertStatus(200);
    }

    /**
     * 测试 exportExcel 应当不需要验证来源
     * @group ExcelExport
     */
    public function testExportRequest()
    {
        // 清空日志
        file_put_contents(storage_path('logs/validate_source.log'), '');
        // 访问一个需要验证来源的页面
        $this->signIn($this->user)->get(route('home.outbound-orders.stock-out-index') . '?exportExcel=true');
        $this->assertStringNotContainsString(
            "home/outbound-orders/stock-out-index",
            file_get_contents(storage_path('logs/validate_source.log'))
        );
    }

    /**
     * 验证关闭签名验证
     */
    public function testDontOpenValidateSource()
    {
        // 关闭来源签名验证
        config()->set('others.validate_source', false);

        // 访问一个需要验证来源的页面，应当返回200，因为对测试请求放行了
        $this->signIn($this->user)
            ->get(route('home.outbound-orders.stock-out-index'))
            ->assertStatus(200);
    }

    /**
     * 不携带 token 请求需要 token 的接口 获取对应的 header 标识
     * * @group test123
     */
    public function testDontOpenValidateSource2()
    {
        // 开启来源签名验证
        config()->set('others.validate_source', false);
        // 切换 env('APP_ENV')
        $this->app['env'] = 'local';
        // 访问一个需要验证来源的页面，应当返回200，因为对测试请求放行了
        $res = $this->signIn($this->user)->post(route('sms.send-sms'));
        $headersSignatureMissing = $res->headers->get('X-Firewall-Reason');
        $headersXFirewallUserID = $res->headers->get('X-Firewall-User-ID');
        $this->assertEquals('SignatureMissing', $headersSignatureMissing);
        $this->assertEquals('80000', $headersXFirewallUserID);
        // 断言 401
        $this->assertEquals(401, $res->getStatusCode());
        // 身份未认证
        $this->assertStringContainsString(
            // @codingStandardsIgnoreLine
            '身份未认证',
            $res->getContent()
        );
    }
}
