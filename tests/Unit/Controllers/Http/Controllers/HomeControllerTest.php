<?php

namespace Http\Controllers;

use App\Warehouse;
use Database\Seeders\AdminUserSeeder;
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
        $this->seed(AdminUserSeeder::class);

        factory(Warehouse::class)->create([
            'id' => 1,
            'currency' => '',
        ]);
    }

    /**
     * 测试给前端返回的仓库数据是否包含多币种
     * @test
     * @group test-return-warehouse-currency-param
     */
    public function testItWarehouseList()
    {
        $response = $this->get(route('warehouses'));
        $response->assertOk();
        $data = $response->content();
        $data = json_decode($data, true);
        $this->assertEquals(Warehouse::CURRENCY_USD, $data['data'][0]['currency']);
    }
}
