<?php

namespace Http\Controllers\Home\WarehouseCommoditiesControllerTest;

use App\User;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class BatchTest extends TestCase
{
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
     * @return void
     */
    public function testBatch()
    {
        $user = User::query()->find(80000);
        $this->signIn($user);

        $response = $this->get(route('home.warehouse-commodities.batch', ['id' => 2]));
        $response->assertStatus(200);

        $response = $this->get(route('home.warehouse-commodities.batch', ['id' => 'zxc']));
        $response->assertStatus(400);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);
    }
}
