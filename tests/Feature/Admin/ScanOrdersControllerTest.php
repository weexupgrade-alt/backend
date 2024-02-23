<?php

namespace Tests\Feature\Admin;

use App\Jobs\ChargeJob;
use App\OrderAddress;
use App\OutboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class ScanOrdersControllerTest extends FeatureTestCase
{
    use WithFaker;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ]);
    }

    /**
     * 小包出库批量出库 - 成功
     * @group OutboundOrders
     */
    public function testScanOrdersBatchScanSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        // 将创建的订单手动设为未扣费状态
        $order->changeState(OutboundOrder::STATE_UNCHARGED);
        $this->expectsJobs(ChargeJob::class);
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.batch-charge'),
            ['ids' => [$order->id]]
        )->assertStatus(200);
    }

    /**
     * 小包出库更新 - 成功
     * @group OutboundOrders
     */
    public function testScanOrdersUpdateSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => $this->faker->numberBetween(10, 50),
                'actual_length' => $this->faker->numberBetween(10, 50),
                'actual_width' => $this->faker->numberBetween(10, 50),
                'actual_height' => $this->faker->numberBetween(1, 10),
            ]
        )->assertStatus(200);
    }

    /**
     * 小包出库更新 - 失败，实际长宽高不是数字
     * @group OutboundOrders
     */
    public function testScanOrdersUpdateFailedWithWrongDimensions()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $dimensions = [1, 2, 'a'];
        shuffle($dimensions);
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => $this->faker->numberBetween(10, 50),
                'actual_length' => array_pop($dimensions),
                'actual_width' => array_pop($dimensions),
                'actual_height' => array_pop($dimensions),
            ]
        )->assertStatus(422)->assertSee('\u5b9e\u9645\u957f\u5bbd\u9ad8\u5fc5\u987b\u90fd\u4e3a\u6570\u5b57\uff0c\u8bf7\u68c0\u67e5\u8f93\u5165'); // 实际长宽高必须填写，请检查输入
    }

    /**
     * 小包出库批量出库失败 - 获取的 priceTable 不正确
     * @group OutboundOrders
     */
    public function testScanOrdersBatchScanWithWrongPriceTableFail()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        // 将创建的订单手动设为未扣费状态
        $order->state = OutboundOrder::STATE_UNCHARGED;
        $order->price_table = ['empty' => null];
        $order->save();
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.batch-charge'),
            ['ids' => [$order->id]]
        )->assertStatus(200)
            ->assertJsonFragment(['fail' => 1]);
    }

    /**
     * 小包出库批量出库失败 - 获取的 priceTable 费用信息为空
     * @group OutboundOrders
     */
    public function testScanOrdersBatchScanWithWrongItemsFail(): void
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        // 将创建的订单手动设为未扣费状态
        $order->state = OutboundOrder::STATE_UNCHARGED;
        $order->price_table = ['sum' => 1];
        $order->save();
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.batch-charge'),
            ['ids' => [$order->id]]
        )->assertStatus(200)
            ->assertJsonFragment(['fail' => 1]);
    }

    /**
     * 小包出库批量出库失败 - 出库单扣费中
     * @group OutboundOrders
     */
    public function testScanOrdersBatchScanWithChargingStateFail(): void
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        $order->state = OutboundOrder::STATE_CHARGING;
        $order->save();
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.batch-charge'),
            ['ids' => [$order->id]]
        )->assertStatus(200)
            ->assertJsonFragment(['fail' => 1]);
    }

    /**
     * 小包出库批量出库失败 - 出库单状态不正确
     * @group OutboundOrders
     */
    public function testScanOrdersBatchScanWithWrongStateFail()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.batch-charge'),
            ['ids' => [$order->id]]
        )->assertStatus(200)
            ->assertJsonFragment(['fail' => 1]);
    }

    /**
     * @group remove-like
     */
    public function testUnchargedOrdersSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        $order->state = OutboundOrder::STATE_UNCHARGED;
        $order->save();

        $response = $this->adminSignIn()->get(
            route('admin.scan-order.uncharged', ['queryOrderId' => $order->orderId])
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data['total']);
    }
}
