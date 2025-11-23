<?php

namespace Tests\Feature\Middleware;

use App\AdminUser;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class AdminMiddlewareTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->withoutExceptionHandling();
    }


    /**
     * 管理员只能在一处登录
     */
    public function testUniqueLogin()
    {
        $admin = AdminUser::first();

        $response = $this->post(route('admin.login'), [
            'username' => $admin->username,
            'password' => 'deeppass'
        ]);
        $response->assertStatus(200);
        $oldToken = $response->json('access_token');
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $oldToken
        ])->get(route('admin.me'))->assertStatus(200);

        sleep(2); // 等待2秒，确保时间戳不一样
        // 重新登录
        $this->post(route('admin.login'), [
            'username' => $admin->username,
            'password' => 'deeppass'
        ])->assertStatus(200);

        // 此时用旧的token访问，应该是无效的，返回 401
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $oldToken
        ])->get(route('admin.me'));
        $response->assertStatus(401);
        $this->assertEquals($response->json('message'), '您已在另一台设备上登录，您已被登出');
    }

    /**
     * 不同的来源可以同时登录
     */
    public function testUniqueLoginWithDifferenceSource()
    {
        $admin = AdminUser::first();

        $response = $this->post(route('admin.login'), [
            'username' => $admin->username,
            'password' => 'deeppass'
        ]);
        $response->assertStatus(200);
        $oldToken = $response->json('access_token');
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $oldToken
        ])->get(route('admin.me'))->assertStatus(200);

        sleep(2); // 等待2秒，确保时间戳不一样
        // 重新登录，但是是从 PDA 来的
        $this->withHeaders([
            'Zipto-Source' => 'PDA'
        ])->post(route('admin.login'), [
            'username' => $admin->username,
            'password' => 'deeppass'
        ])->assertStatus(200);

        // 此时用旧的token访问，应该是有效的，仍然能登录
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $oldToken,
            'Zipto-Source' => 'Web'
        ])->get(route('admin.me'));
        $response->assertStatus(200);
    }
}
