<?php

namespace Http\Controllers\Admin;

use App\AdminUser;
use App\OrderAddress;
use App\ReturnOrder;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\Traits\SignIn;

class ReturnOrdersControllerTest extends \Tests\old\TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargePackages')->withAnyArgs()->andReturn([]);
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ]
            ]);
        });
    }

    /**
     * 批量订单id查询
     * @test
     * @group zpc-0604
     * @return void
     */
    public function testIndexBatchOrderIdQuery()
    {
        $warehouse = factory(Warehouse::class)->create();

        $adminuser = AdminUser::query()->first();
        $adminuser->default_warehouse = $warehouse->id;
        $adminuser->save();

        $orderLists = [
            'order1' => factory(ReturnOrder::class)->create([
                'warehouse_id' => $warehouse->id,
            ]),
            'order2' => factory(ReturnOrder::class)->create([
                'warehouse_id' => $warehouse->id,
            ]),
        ];
        foreach ($orderLists as $key => $value) {
            factory(OrderAddress::class)->create([
                'orderable_id' => $value->id,
                'orderable_type' => ReturnOrder::class
            ]);
        }

        $this->adminSignIn();
        // 查询单个
        $response = $this->get('/admin/return-orders?' . http_build_query([
                'queryOrderId' => $orderLists['order1']->orderId
            ]));

        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 查询两个
        $response = $this->get('/admin/return-orders?' . http_build_query([
                'queryOrderId' => $orderLists['order1']->orderId . ',' . $orderLists['order2']->orderId
            ]));

        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }
}
