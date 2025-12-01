<?php

namespace Tests\Feature\Middleware;

use App\User;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class RequestMiddlewareTest extends FeatureTestCase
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
     * HEAD 方式的 导出请求，应该由 RequestMiddleware 直接响应
     */
    public function testExportWithHeadMethod()
    {
        $response = $this->call('HEAD', route('home.outbound-orders.stock-out-index') . '?exportExcel=true')
            ->assertStatus(200);
        $this->assertEquals($response->json('message'), 'ok');
    }
}
