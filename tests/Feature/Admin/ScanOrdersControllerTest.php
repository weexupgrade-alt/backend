<?php

namespace Tests\Feature\Admin;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Jobs\ChargeJob;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\PackingMaterial;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Cache;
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
     * 一件代发批量扣费 - 成功
     * @group OutboundOrders
     * @group outbound-validation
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
     * 测试批量扣费，其他进程正在处理时，应当不成功
     */
    public function testScanOrdersBatchScanWhileLock()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
                OutboundOrder::TYPE_TRANSFER,
            ]),
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        // 这里先获得锁，这样让后面请求无法获得锁
        $lock = Cache::lock($order->orderId . "_charging");
        $lock->get();

        // 将创建的订单手动设为未扣费状态
        $order->changeState(OutboundOrder::STATE_UNCHARGED);
        $this->doesntExpectJobs(ChargeJob::class);
        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.batch-charge'),
            ['ids' => [$order->id]]
        );
        $response->assertStatus(200);
        $this->assertEquals(1, $response->json('data.fail'));

        // 订单状态不会变化
        $this->assertEquals(OutboundOrder::STATE_UNCHARGED, $order->refresh()->state);
    }

    /**
     * 批量扣费 显性校验
     * @group outbound-validation
     */
    public function testScanOrdersValidation()
    {
        // 非整数类型的 ID
        $response = $this->adminSignIn()
            ->patchJson(route('admin.scan-order.batch-charge'), [
                'ids' => ['invalid-string']
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'ids.0 必须是个整数',
            ]);

        // 小于 1 的 ID
        $response = $this->adminSignIn()
            ->patchJson(route('admin.scan-order.batch-charge'), [
                'ids' => [0]
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'ids.0 的最小长度为 1 位',
            ]);

        // 无效的 Snowflake ID
        $invalidSnowflakeId = 'abc123';
        $response = $this->adminSignIn()
            ->patchJson(route('admin.scan-order.batch-charge'), [
                'ids' => [$invalidSnowflakeId]
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'ids.0 必须是个整数',
            ]);

        // 5. 测试空的 ids
        $response = $this->adminSignIn()
            ->patchJson(route('admin.scan-order.batch-charge'), [
                'ids' => []
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'ids 字段必须填写',
            ]);
    }


    /**
     * @return void
     * 测试几何扫描出库 -成功
     * @group OutboundOrdersGeometry
     */
    public function testScanOrdersIsUpdateSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.updateGeometryScan', ['id' => $order->id]),
        )->assertStatus(200);
        // 需要验证一下出库单状态
        $order->refresh();
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_MEASUREMENT, $order->state);
    }


    /**
     * 当渠道有 体积重时 ，扫描出库必填长宽高
     */
    public function testScanOrdersUpdateWhileVolumeWeight()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
            'shipping_channel_key' => 'UPS_GRD', // 渠道有 体积重
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', [
                'id' => $order->id,
                'actual_weight' => 100,
            ]),
        );
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '订单渠道为 UPS_GRD ，需提交长宽高',
        ]);
    }

    /**
     * 订单出库更新 - 尺寸只填写部分，应当默认长宽高为0
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testScanOrdersUpdateWithPartialDimensions()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
            'shipping_channel_key' => 'PAC_SS', // 渠道没有体积重
        ]);

        if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
            $order->bill_third_party_account = 12345;
            $order->bill_third_party_postal_code = 12345;
            $order->save();
        }

        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);

        $weight = $this->faker->numberBetween(10, 50);
        $length = $this->faker->numberBetween(50, 100);

        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => $weight,
                'actual_length' => $length,
            ]
        );
        $response->assertStatus(200);
        $order->refresh();
        $this->assertEquals($order->actual_weight, $weight);

        // 尺寸只提交了长度，则尺寸应当都为null
        $this->assertEquals($order->actual_length, null);
        $this->assertEquals($order->actual_width, null);
        $this->assertEquals($order->actual_height, null);
    }

    /**
     * 订单出库更新 - 尺寸 和 重量 都更新成功
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testScanOrdersUpdateSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);

        if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
            $order->bill_third_party_account = 12345;
            $order->bill_third_party_postal_code = 12345;
            $order->save();
        }

        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);

        $weight = $this->faker->numberBetween(10, 50);
        // 刻意长宽高以此递减，这样方便断言，不然会被 修正长宽高的逻辑 修正
        $length = $this->faker->numberBetween(50, 100);
        $width = $this->faker->numberBetween(30, 50);
        $height = $this->faker->numberBetween(1, 30);


        $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => $weight,
                'actual_length' => $length,
                'actual_width' => $width,
                'actual_height' => $height,
            ]
        )->assertStatus(200);
        $order->refresh();
        $this->assertEquals($order->actual_weight, $weight);
        $this->assertEquals($order->actual_length, $length);
        $this->assertEquals($order->actual_width, $width);
        $this->assertEquals($order->actual_height, $height);
    }

    /**
     * 订单出库更新 - 成功且更新机器人作业
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testScanOrdersUpdateMarkOrderJobSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);

        if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
            $order->bill_third_party_account = 12345;
            $order->bill_third_party_postal_code = 12345;
            $order->save();
        }

        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        // 拣货作业
        $robotTask = factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => $order->isThird() ? BulkOutboundOrder::class : OutboundOrder::class,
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
            ]
        )->assertStatus(200);
        // 拣货作业状态更新
        $this->assertEquals(RobotOrderJob::STATE_OUTBOUND, $robotTask->job->refresh()->state);
        $this->assertEquals(RobotOrderJobTask::STATE_OUTBOUND, $robotTask->refresh()->state);
    }

    /**
     * 小包出库更新 - 成功且更新混合拣货作业
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testScanOrdersUpdateMarkHybridPickingOrderJobSuccess()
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
        // 拣货作业
        $robotTask = factory(HybridPickingOrderJobTask::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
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
            ]
        )->assertStatus(200);
        // 拣货作业状态更新
        $this->assertEquals(HybridPickingOrderJob::STATE_OUTBOUND, $robotTask->job->refresh()->state);
        $this->assertEquals(HybridPickingOrderJobTask::STATE_OUTBOUND, $robotTask->refresh()->state);
    }

    /**
     * 小包出库更新 - 失败，实际长宽高不是数字
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testScanOrdersUpdateFailedWithWrongDimensions()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $dimensions = [1, 2, 'a'];
        // shuffle($dimensions);
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => $this->faker->numberBetween(10, 50),
                'actual_length' => array_pop($dimensions),
                'actual_width' => array_pop($dimensions),
                'actual_height' => array_pop($dimensions),
            ]
        )->assertStatus(400)->assertSee('\u51fa\u5e93\u957f\u5ea6\u5fc5\u987b\u662f\u6570\u5b57'); // 出库高度 必须是数字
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
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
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
     * 出库批量出库失败 - 出库单状态不正确
     * @group OutboundOrders
     */
    public function testScanOrdersBatchScanWithWrongStateFail()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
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
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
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

    /**
     * 扫描出库撤销 - 成功
     * @group OutboundOrders
     */
    public function testScanOrdersRevertSuccess()
    {
        // 先测试 扫描订单的 revert
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'actual_weight' => $this->faker->numberBetween(100, 50000),
            'actual_length' => $this->faker->numberBetween(10, 100),
            'actual_width' => $this->faker->numberBetween(10, 100),
            'actual_height' => $this->faker->numberBetween(10, 100),
            'scan_order_at' => Carbon::now(),
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);
        $order->changeState(OutboundOrder::STATE_UNCHARGED);
        $this->assertNotNull($order->scan_order_at);
        $this->assertNotNull($order->actual_weight);
        $this->assertNotNull($order->actual_length);
        $this->assertNotNull($order->actual_width);
        $this->assertNotNull($order->actual_height);
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.revert', ['id' => $order->id]),
        )->assertStatus(200);
        $order->refresh();
        // 订单状态回到已清点
        $this->assertEquals(OutboundOrder::STATE_SORTED, $order->state);
        // 清空扫描时间
        $this->assertNull($order->scan_order_at);
        // 清空扫描时填写的实重实长实宽实高
        $this->assertNull($order->actual_weight);
        $this->assertNull($order->actual_length);
        $this->assertNull($order->actual_width);
        $this->assertNull($order->actual_height);

        // 测试 批量中转 订单的 revert
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER,
            'scan_order_at' => Carbon::now()
        ]);
        $order->changeState(BulkOutboundOrder::STATE_UNCHARGED);
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.revert', ['id' => $order->id]),
        )->assertStatus(200);
        $order->refresh();
        // 订单状态回到等待发货
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SHIP, $order->state);
    }

    /**
     * 添加包材 成功
     * @return void
     * @group outbound-validation
     */
    public function testApplyPackingMaterialValidation()
    {
        $material = factory(PackingMaterial::class)->create([
            'charge' => 10.0,
            'height' => 10,
            'width' => 10,
            'length' => 10,
        ]);

        // 创建订单
        $order = factory(OutboundOrder::class)->create([
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);

        $response = $this->adminSignIn()->json(
            'PATCH',
            route('admin.scan-order.apply-packing-material', ['id' => $order->id]),
            [
                'material_id' => $material->id,
            ]
        );
        $response->assertStatus(200);

        // 检查订单是否更新
        $updatedOrder = $order->fresh();
        $this->assertEquals($material->charge, $updatedOrder->packing_charge);
        $this->assertEquals($material->height, $updatedOrder->actual_height);
        $this->assertEquals($material->width, $updatedOrder->actual_width);
        $this->assertEquals($material->length, $updatedOrder->actual_length);
        $this->assertEquals('cm', $updatedOrder->dimension_unit);
    }

    /**
     * 物流渠道转换 - 成功
     * @group OutboundOrders
     */
    public function testShippingChannelTransformSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'shipping_channel_key' => 'ZIPTO_EXP'
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'weight' => 449,
            'length' => 5,
            'width' => 5,
            'height' => 1,
        ]);

        factory(OrderItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'orderable_id' => $order->id,
        ]);


        $response = $this->adminSignIn()->postJson(
            route('admin.scan-order.shipping-channel-transform'),
            [
                'id' => $order->id,
                'actual_weight' => 450,
                'actual_length' => 20,
                'actual_width' => 30,
                'actual_height' => 40,
            ]
        );

        $response->assertStatus(200);
        $this->assertArrayHasKey('data', $response->json());
        $this->assertArrayHasKey('origin_shipping_channel', $response->json('data'));
        $this->assertArrayHasKey('charge_shipping_channel', $response->json('data'));
        $this->assertNotEquals($response->json('data')['origin_shipping_channel'], $response->json('data')['charge_shipping_channel']);
        $this->assertEquals('ZIPTO_EXP', $response->json('data')['origin_shipping_channel']);
        $this->assertEquals('ZIPTO_EXP_PLUS', $response->json('data')['charge_shipping_channel']);
    }

    /**
     * 物流渠道转换 - 订单不存在
     * @group OutboundOrders
     */
    public function testShippingChannelTransformOrderNotFound()
    {
        $response = $this->adminSignIn()->postJson(
            route('admin.scan-order.shipping-channel-transform'),
            [
                'id' => 999999,
                'actual_weight' => 10,
                'actual_length' => 20,
                'actual_width' => 30,
                'actual_height' => 40
            ]
        );

        $response->assertStatus(422);
        $this->assertStringContainsString('订单不存在', $response->json('message'));
    }

    /**
     * 物流渠道转换 - 非一件代发订单
     * @group OutboundOrders
     */
    public function testShippingChannelTransformNotOutboundOrder()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => 'OTHER_TYPE'
        ]);

        $response = $this->adminSignIn()->postJson(
            route('admin.scan-order.shipping-channel-transform'),
            [
                'id' => $order->id,
                'actual_weight' => 10,
                'actual_length' => 20,
                'actual_width' => 30,
                'actual_height' => 40
            ]
        );

        $response->assertStatus(422);
        $this->assertStringContainsString('仅一件代发订单支持渠道转换', $response->json('message'));
    }

    /**
     * 物流渠道转换 - 参数验证失败
     * @group OutboundOrders
     */
    public function testShippingChannelTransformValidationFailed()
    {

        $response = $this->adminSignIn()->postJson(
            route('admin.scan-order.shipping-channel-transform'),
            [
                'id' => 1,
                'actual_weight' => 'invalid',
                'actual_length' => 'invalid',
                'actual_width' => 'invalid',
                'actual_height' => 'invalid',
                'postal_code' => '12345'
            ]
        );

        $response->assertStatus(400);
    }
}
