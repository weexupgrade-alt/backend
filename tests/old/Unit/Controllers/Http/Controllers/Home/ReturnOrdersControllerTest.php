<?php

namespace Http\Controllers\Home;

use App\OrderAddress;
use App\ReturnOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\Traits\SignIn;

class ReturnOrdersControllerTest extends \Tests\old\TestCase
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
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargePackages')->withAnyArgs()->andReturn([]);
        });
    }

    /**
     * @test
     * @group zpc-0604
     * @return void
     */
    public function testIndexBatchQuery(): void
    {
        $arrData = [
            'order1' => factory(ReturnOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
            'order2' => factory(ReturnOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
            'order3' => factory(ReturnOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
        ];
        foreach ($arrData as $k => $v) {
            factory(OrderAddress::class)->create([
                'orderable_id' => $v->id,
                'orderable_type' => ReturnOrder::class
            ]);
        }

        // 登陆
        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);

        // 单个查询
        $response = $this->get('/home/return-orders?' . http_build_query([
                'queryOrderId' => $arrData['order1']->orderId,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询
        $response = $this->get('/home/return-orders?' . http_build_query([
                'queryOrderId' => $arrData['order1']->orderId . ',' . $arrData['order2']->orderId,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }
}
