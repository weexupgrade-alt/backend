<?php

namespace Tests\Feature\Admin;

use App\AdminUser;
use App\Commodity;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\OrderAddress;
use App\OutboundOrder;
use App\ReturnOrder;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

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
        $this->adminSignIn(factory(AdminUser::class)->create())->get(
            route('admin.return-orders.show', ['return_order' => $order->id])
        )->assertStatus(200)->assertSee($order->id)
            ->assertSee($address->id);
    }
    /**
     * 退件订单日期筛选查看 - 成功
     * @group ReturnOrders
     */
    public function testReturnOrdersDateFilterShowSuccess()
    {
        $adminUser = factory(AdminUser::class)->create();
        $hiddenOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => $adminUser->default_warehouse,
            'created_at' => Carbon::now()->subDays(8)
        ]);
        $showOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => $adminUser->default_warehouse,
            'created_at' => Carbon::now()->subDays(4)
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $showOrder->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $startDate = Carbon::now()->subDays(7);
        $endDate = Carbon::now();
        $this->adminSignIn($adminUser)->get(
            route(
                'admin.return-orders.index',
                ['queryDateRange' => "{$startDate->format('Y-m-d')} - {$endDate->format('Y-m-d')}"]
            )
        )->assertStatus(200)->assertDontSee($hiddenOrder->id)->assertSee($showOrder->id);
    }

    public function testDestroySuccess()
    {
        // 创建一个测试订单
        $order = factory(ReturnOrder::class)->create();
        // 调用 destroy 方法
        // $response = $this->delete("/admin/return-orders/{$order->id}");

        $this->adminSignIn(factory(AdminUser::class)->create())->delete(
            route('admin.return-orders.destroy', $order->id)
        )->assertStatus(200);

        // 断言订单已被删除
        $this->assertNotNull($order->fresh()->deleted_at);
    }
}
