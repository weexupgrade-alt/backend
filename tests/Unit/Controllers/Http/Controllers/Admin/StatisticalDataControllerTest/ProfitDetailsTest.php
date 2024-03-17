<?php

namespace Http\Controllers\Admin\StatisticalDataControllerTest;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Tests\Traits\SignIn;

class ProfitDetailsTest extends TestCase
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
    public function testProfitStatements(): void
    {
        $this->adminSignIn();
        $baseUrl = 'admin.statistical-data.profit-details';

        $url = route($baseUrl);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('created at 字段必须填写', $content['message']);

        $url = route($baseUrl, [
            'user_id' => 'asdsd',
            'created_at' => date('Y-m-d'),
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'user_id' => '80000',
            'admin_user_id' => 'asdasd',
            'created_at' => date('Y-m-d'),
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('admin user id 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'user_id' => '80000',
            'admin_user_id' => '1',
            'created_at' => 'asdasd',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('created at 必须是一个合法的日期', $content['message']);
    }
}
