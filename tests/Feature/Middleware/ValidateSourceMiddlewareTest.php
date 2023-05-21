<?php

namespace Tests\Feature\Middleware;

use App\User;
use Tests\FeatureTestCase;

class ValidateSourceMiddlewareTest extends FeatureTestCase
{
    /**
     * 如果没有签名，则应该记录到 validate_source 日志
     */
    public function testWithoutSign()
    {
        $user = factory(User::class)->make(['balance' => 100, 'credit' => 100, 'confirmed_clause' =>  true, 'email_verify' => 1]);
        $this->mockUserPanel($user->getAttributes());
        $user->save();
        $this->signIn($user);

        // 访问一个需要验证来源的页面
        $this->get(route('home.outbound-orders.stock-out-index'))->assertStatus(200);
        // 断言有日志记录
        $this->assertFileExists(storage_path('logs/validate_source.log'));
        // 断言日志内容
        $this->assertStringContainsString("home/outbound-orders/stock-out-index", file_get_contents(storage_path('logs/validate_source.log')));
    }

    /**
     * 传入错误的签名，应该返回403
     */
    public function testWithInvalidSign()
    {
        $user = factory(User::class)->make(['balance' => 100, 'credit' => 100, 'confirmed_clause' =>  true, 'email_verify' => 1]);
        $this->mockUserPanel($user->getAttributes());
        $user->save();
        $this->signIn($user);

        // 访问一个需要验证来源的页面, 但传入错误的签名，应该返回403
        $url = route('home.outbound-orders.stock-out-index')
            . "?signature=" . urlencode('{"iv":"1c270a9c8ecd65b3078101ab7771fa10","encrypted":"5f9067c2602886b0e6f90fbe5fca32de"}');
        $this->get($url)->assertStatus(403);
    }
}
