<?php

namespace Http\Controllers\Admin\StatisticalDataControllerTest;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Tests\Traits\SignIn;

class SalesPerformancesTest extends TestCase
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
    public function testSalesPerformances(): void
    {
        $this->adminSignIn();
        $baseUrl = 'admin.statistical-data.sales-performances';
        $url = route($baseUrl);
        $response = $this->get($url);
        $response->assertOk();

        $url = route($baseUrl, [
            'duration' => 'day',
        ]);
        $response = $this->get($url);
        $response->assertOk();
    }
}
