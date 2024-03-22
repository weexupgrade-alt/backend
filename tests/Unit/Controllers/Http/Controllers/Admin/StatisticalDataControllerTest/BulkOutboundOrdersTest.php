<?php

namespace Http\Controllers\Admin\StatisticalDataControllerTest;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Tests\Traits\SignIn;

class BulkOutboundOrdersTest extends TestCase
{
    // 方便生成fake数据
    use WithFaker;
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testBulkOutboundOrders(): void
    {
        $this->adminSignIn();
        $baseUrl = 'admin.statistical-data.bulk-outbound-orders';
        $url = route($baseUrl);
        $response = $this->get($url);
        $response->assertOk();

        $url = route($baseUrl, [
            'userId' => 'asdasd',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'userId' => 1,
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 的最小长度为 80000 位', $content['message']);

        $url = route($baseUrl, [
            'userId' => 80000,
            'warehouseId' => 'asdasd',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('warehouse id 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'userId' => 80000,
            'warehouseId' => 12.22,
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('warehouse id 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'userId' => 80000,
            'warehouseId' => 1,
        ]);
        $response = $this->get($url);
        $response->assertOk();
    }
}
