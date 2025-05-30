<?php

namespace Tests\Feature\Admin;

use App\BulkOutboundOrder;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Commodity;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class BulkScanOrdersControllerTest extends FeatureTestCase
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
     * 大宗出库更新 - 成功且更新机器人作业
     * @group BulkOutboundOrders
     */
    public function testScanOrdersUpdateMarkOrderJobSuccess()
    {
        $commodity = factory(Commodity::class)->create();
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $commodity = factory(Commodity::class)->create();
        factory(OrderItem::class, 1)->create([
            'orderable_id' => $order->id,
            'orderable_type' => BulkOutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);

        $order->changeState(BulkOutboundOrder::STATE_SORTED);
        // 拣货作业
        $robotTask = factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => BulkOutboundOrder::class,
            'state' => RobotOrderJobTask::STATE_SCANNED
        ]);
        // 切换作业状态为已扫描
        $robotTask->job->checkTaskScaned();

        $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => $this->faker->numberBetween(10, 50),
                'actual_length' => $this->faker->numberBetween(10, 50),
                'actual_width' => $this->faker->numberBetween(10, 50),
                'actual_height' => $this->faker->numberBetween(1, 10),
                'order_items' => [
                    [
                        'barcode' => $commodity->barCode,
                        'count' => 2,
                    ],
                ],
            ]
        )->assertStatus(200);
        // 拣货作业状态更新
        $this->assertEquals(RobotOrderJob::STATE_OUTBOUND, $robotTask->job->refresh()->state);
        $this->assertEquals(RobotOrderJobTask::STATE_OUTBOUND, $robotTask->refresh()->state);
    }

    /**
     * 大宗出库更新 - 成功且更新混合拣货作业
     * @group BulkOutboundOrders
     */
    public function testScanOrdersUpdateMarkHybridPickingOrderJobSuccess()
    {
        $commodity = factory(Commodity::class)->create();
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        factory(OrderItem::class, 1)->create([
            'orderable_id' => $order->id,
            'orderable_type' => BulkOutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);

        $order->changeState(BulkOutboundOrder::STATE_SORTED);
        // 拣货作业
        $robotTask = factory(HybridPickingOrderJobTask::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => BulkOutboundOrder::class,
            'state' => HybridPickingOrderJobTask::STATE_SCANNED
        ]);
        // 切换作业状态为已扫描
        $robotTask->job->checkTaskScaned();

        $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => $this->faker->numberBetween(10, 50),
                'actual_length' => $this->faker->numberBetween(10, 50),
                'actual_width' => $this->faker->numberBetween(10, 50),
                'actual_height' => $this->faker->numberBetween(1, 10),
                'order_items' => [
                    [
                        'barcode' => $commodity->barCode,
                        'count' => 2,
                    ],
                ],
            ]
        )->assertStatus(200);
        // 拣货作业状态更新
        $this->assertEquals(HybridPickingOrderJob::STATE_OUTBOUND, $robotTask->job->refresh()->state);
        $this->assertEquals(HybridPickingOrderJobTask::STATE_OUTBOUND, $robotTask->refresh()->state);
    }
}
