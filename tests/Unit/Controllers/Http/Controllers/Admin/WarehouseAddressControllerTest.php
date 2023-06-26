<?php

namespace Http\Controllers\Admin;

use App\Warehouse;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Traits\SignIn;

class WarehouseAddressControllerTest extends \Tests\TestCase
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
        $this->seed(TestingSeeder::class);
    }

    /**
     * 设置仓库币种
     * @test
     * @group test-warehouse-set-currency
     * @return void
     */
    public function testSetWarehouseCurrency()
    {
        // 传入错误的币种
        $params = [
            "code" => "IL1",
            "country" => "US",
            "contact_name" => "PAC_IL",
            "phone" => "7739402691",
            "postal_code" => "60632",
            "state" => "IL",
            "city" => "Chicago",
            "street1" => "4101",
            "street2" => " W 42nd  Pl",
            "type" => "official",
            "gmt_offset" => "gmt-6",
            "active" => true,
            "has_truck_service" => false,
            "id" => 1,
            "created_at" => "2023-02-27T14:07:50.000000Z",
            "updated_at" => "2023-02-27T14:07:50.000000Z",
            "currency" => null,
        ];
        $warehouse = Warehouse::query()->first();
        $response = $this->adminSignIn()->patch('/admin/warehouse-address/' . $warehouse->id, $params);
        $response->assertStatus(400);

        // 设置正常的币种
        $params['currency'] = Warehouse::CURRENCY_CAD;
        $response = $this->adminSignIn()->patch('/admin/warehouse-address/' . $warehouse->id, $params);
        $response->assertStatus(200);
        $warehouse = Warehouse::query()->where(['id' => $warehouse->id])->first();
        $this->assertEquals(Warehouse::CURRENCY_CAD, $warehouse->currency);

        // 测试覆盖币种失败
        $params['currency'] = Warehouse::CURRENCY_USD;
        $response = $this->adminSignIn()->patch('/admin/warehouse-address/' . $warehouse->id, $params);
        $response->assertStatus(200);
        $warehouse = Warehouse::query()->where(['id' => $warehouse->id])->first();
        $this->assertEquals(Warehouse::CURRENCY_CAD, $warehouse->currency);
    }
}
