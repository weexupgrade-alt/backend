<?php

namespace Tests\Feature\Admin;

use App\AdminUser;
use App\OrderAddress;
use App\ReturnOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Illuminate\Foundation\Testing\WithFaker;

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
    }

    /**
     * 退件订单-查看 - 成功
     * @group OutboundOrders
     */
    public function testReturnOrdersShowSuccess()
    {
        $this->withoutExceptionHandling();
        $order = factory(ReturnOrder::class)->create();
        $address = factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $this->adminSignIn(factory(AdminUser::class)->create())->get(
            route('admin.return-orders.show', ['return_order' => $order->id])
        )->assertStatus(200)->assertSee($order->id)
            ->assertSee($address->id);
    }
}
