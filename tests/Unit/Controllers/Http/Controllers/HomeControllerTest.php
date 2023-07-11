<?php

namespace Tests\Unit\Controllers\Http\Controllers;

use App\Warehouse;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Traits\SignIn;

class HomeControllerTest extends \Tests\TestCase
{
    // 回滚测试数据
    use DatabaseTransactions;
    // 方便生成fake数据
    use WithFaker;
    // 方便登录
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * 测试给前端返回的仓库数据是否包含多币种
     * @test
     * @group test-return-warehouse-currency-param
     */
    public function testItWarehouseList()
    {
        factory(Warehouse::class)->create();

        $response = $this->adminSignIn()->get('/admin/warehouse-address');
        $response->assertOk();
        $data = $response->content();
        $data = json_decode($data, true);
        $this->assertEquals(Warehouse::CURRENCY_USD, $data['data'][0]['currency']);
    }
}
