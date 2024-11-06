<?php


use App\Commodity;
use App\OrderAddress;
use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class GeometryScanOrdersControllerTest extends FeatureTestCase
{
    use WithFaker;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([
            'credit'  => 1000,
            'balance' => 1000,
        ]);
    }


    /**
     * User: Yan
     * DateTime: 2024/11/6
     * @return void
     * @group testScanOrdersGeometryUpdateSuccess
     * 测试不含长宽高 实重的数量
     */
    public function testScanOrdersGeometryUpdateSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id'      => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $this->adminSignIn()->patchJson(
            route('admin.geometry.scan-order.update', ['id' => $order->id])
        )->assertStatus(200);
    }
}
