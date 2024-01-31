<?php

namespace Http\Controllers\Home\WarehouseCommoditiesControllerTest;

use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class IndexTest extends TestCase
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
    public function testIndex()
    {
        $user = User::query()->find(80000);
        $this->signIn($user);

        $response = $this->get(route('home.warehouse-commodities.index'));
        $response->assertStatus(200);

        $response = $this->get(route('home.warehouse-commodities.index', ['warehouseId' => 'zxc']));
        $response->assertStatus(400);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals('warehouse id 必须是数字', $content['message']);

        $response = $this->get(route('home.warehouse-commodities.index', [
            'isEnabled' => 'zxc'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals('is enabled 字符必须是 true 或 false', $content['message']);

        $response = $this->get(route('home.warehouse-commodities.index', [
            'isEnabled' => true,
            'exportExcel' => 'zxc'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals('export excel 字符必须是 true 或 false', $content['message']);

        $response = $this->get(route('home.warehouse-commodities.index', [
            'isEnabled' => true,
            'exportExcel' => false,
        ]));
        $response->assertStatus(200);
    }
}
