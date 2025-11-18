<?php

namespace Tests\Feature\Home;

use App\OrderAddress;
use App\ReturnOrder;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\SignIn;

class ReturnOrdersControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $user = factory(User::class)->make(['balance' => 100, 'credit' => 100, 'confirmed_clause' =>  true, 'email_verify' => 1]);
        $this->mockUserPanel($user->getAttributes());
        $user->save();
        $this->user = $user;
    }

    /**
     * 退件订单-查看 - 成功
     * @group ReturnOrders
     */
    public function testReturnOrdersShowSuccess()
    {
        $this->withoutExceptionHandling();
        $order = factory(ReturnOrder::class)->create();
        $address = factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $this->signIn($order->user)->get(
            route('home.return-orders.show', ['return_order' => $order->id])
        )->assertStatus(200)->assertSee($order->id)
            ->assertSee($address->id);
    }

    /**
     * 退件订单应该有上架时间
     */
    public function testReturnOrdersShouldHasPutOnAt()
    {
        $order = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $response = $this->signIn($order->user)->get(
            route(
                'home.return-orders.index',
                [
                    'warehouseId' => 1,
                ]
            )
        );
        $response->assertStatus(200);
        $responseOrder = $response->json('data.data.0');
        $this->assertEquals($responseOrder['id'], $order->id);
        $this->assertArrayHasKey('put_on_at', $responseOrder);
    }

    /**
     * 退件订单日期筛选查看 - 成功
     * @group remove-like
     */
    public function testReturnOrdersDateFilterShowSuccess()
    {
        $hiddenOrder = factory(ReturnOrder::class)->create([
            'created_at' => Carbon::now()->subDays(8)
        ]);
        $showOrder = factory(ReturnOrder::class)->create([
            'user_id' => $hiddenOrder->user->id,
            'warehouse_id' => $hiddenOrder->warehouse_id,
            'created_at' => Carbon::now()->subDays(4)
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $showOrder->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $startDate = Carbon::now()->subDays(7);
        $endDate = Carbon::now();
        $this->signIn($hiddenOrder->user)->get(
            route(
                'home.return-orders.index',
                ['queryDateRange' => "{$startDate->format('Y-m-d')} - {$endDate->format('Y-m-d')}"]
            )
        )->assertStatus(200)->assertDontSee($hiddenOrder->id)->assertSee($showOrder->id);

        //验证queryOrderId搜索
        $response = $this->signIn($hiddenOrder->user)->get(
            route(
                'home.return-orders.index',
                ['queryOrderId' => $showOrder->orderId]
            )
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data['total']);
    }

    /**
     * 退件订单状态筛选 - 成功
     * @group ReturnOrders
     */
    public function testReturnOrdersStateFilterSuccess()
    {
        $returnOrder = factory(ReturnOrder::class)->create([
            'created_at' => Carbon::now()->subDays(8)
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class
        ]);

        $response = $this->signIn($returnOrder->user)->get(
            route(
                'home.return-orders.index',
                ['state' => ReturnOrder::STATE_DRAFT]
            )
        );
        $response->assertStatus(200)->assertSee($returnOrder->id);
    }
}
