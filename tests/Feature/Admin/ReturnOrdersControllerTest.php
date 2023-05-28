<?php

namespace Tests\Feature\Admin;

use App\ReturnOrder;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class ReturnOrdersControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 退件订单-查看 - 成功
     * @group OutboundOrders
     */
    public function testReturnOrdersShowSuccess()
    {
        $order = factory(ReturnOrder::class)->create();
        $this->adminSignIn()->get(
            route('admin.return-orders.show', ['return_order' => $order->id])
        )->assertStatus(200)->assertSee($order->id);
    }
}
