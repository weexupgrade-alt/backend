<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\OutboundOrderPickingBatch;
use App\Commodity;
use App\BulkOutboundOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryItem;
use App\Models\RobotOrderJob;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

class BatchSortWithRobotTest extends RobotTestCase
{
    use RefreshDatabase;

    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * batchSortWithRobot - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testBatchSortWithRobotSuccess()
    {
        $warehouseId = 1;
        $batchIds = [];
        for ($j = 0; $j < 6; $j++) {
            /** @var OutboundOrderPickingBatch $batchOutboundOrder */
            $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create([
                'warehouse_id' => $warehouseId,
                'state' => OutboundOrderPickingBatch::STATE_SORTING,
                'batchable_type' => OutboundOrder::class,
            ]);

            // mock 一个类型为「手动」的
            if (0 == $j) {
                $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_MANUAL;
            } else {
                $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
            }
            $batchOutboundOrder->save();

            for ($i = 0; $i < 10; $i++) {
                // 流通区
                if ($i % 2 == 0) {
                    $this->factoryOrder($batchOutboundOrder->id, $warehouseId, Warehouse::AREA_RACK);
                // 密集区
                } else {
                    $this->factoryOrder($batchOutboundOrder->id, $warehouseId, Warehouse::AREA_STACK);
                }
            }

            $batchIds[] = $batchOutboundOrder->id;
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.batch-outbound-orders.batch-sort-with-robot'),
            [
                'batchIds' => $batchIds
            ]
        );

        $response->assertOk();

        $batchOutboundOrders = OutboundOrderPickingBatch::query()
            ->whereIn('id', $batchIds)
            ->where('batchable_type', OutboundOrder::class)
            ->orderByDesc('id')
            ->get();

        /** @var OutboundOrderPickingBatch $batchOutboundOrder */
        foreach ($batchOutboundOrders as $batchOutboundOrder) {
            $this->newRobotCallback($batchOutboundOrder);
        }
    }

    /**
     * batchSortWithRobot - 未查询到有效的拣货批次
     * @test
     * @group Unit/Controllers
     */
    public function testBatchSortWithRobotCantFindBatchOutboundOrders()
    {
        $batchIds = [];
        for ($j = 0; $j < 6; $j++) {
            $batchIds[] = \random_int(1, 100000);
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.batch-outbound-orders.batch-sort-with-robot'),
            [
                'batchIds' => $batchIds
            ]
        );

        $response->assertExactJson([
            'message' => '未查询到有效的拣货批次',
            'code' => 400,
        ]);
    }

    /**
     * batchSortWithRobot - 已存在机器人作业
     * @test
     * @group Unit/Controllers
     */
    public function testBatchSortWithRobotExistRobotJob()
    {
        $warehouseId = 1;
        $batchIds = [];
        for ($j = 0; $j < 4; $j++) {
            /** @var OutboundOrderPickingBatch $batchOutboundOrder */
            $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create([
                'warehouse_id' => $warehouseId,
                'sort_with' => OutboundOrderPickingBatch::SORT_WITH_MANUAL,
                'batchable_type' => OutboundOrder::class,
            ]);
            $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTED;
            $batchOutboundOrder->save();
            \factory(RobotOrderJob::class)->create([
                'batch_id' => $batchOutboundOrder->id
            ]);
            $batchIds[] = $batchOutboundOrder->id;
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.batch-outbound-orders.batch-sort-with-robot'),
            [
                'batchIds' => $batchIds
            ]
        );

        $response->assertExactJson([
            'message' => '拣货批次-' . $batchIds[3] . '-已存在机器人作业，请勿重复操作',
            'code' => 400,
        ]);
    }

    /**
     * batchSortWithRobot - 正在创建机器人作业
     * @test
     * @group Unit/Controllers
     */
    public function testBatchSortWithRobotCreatingRobotJob()
    {
        $warehouseId = 1;
        $batchIds = [];
        for ($j = 0; $j < 4; $j++) {
            /** @var OutboundOrderPickingBatch $batchOutboundOrder */
            $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create([
                'warehouse_id' => $warehouseId,
                'sort_with' => OutboundOrderPickingBatch::SORT_WITH_MANUAL,
                'batchable_type' => OutboundOrder::class,
            ]);
            $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTED;
            $batchOutboundOrder->save();
            // 模拟上锁
            Cache::put('batch_create_robot_job_' . $batchOutboundOrder->id, 1);
            $batchIds[] = $batchOutboundOrder->id;
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.batch-outbound-orders.batch-sort-with-robot'),
            [
                'batchIds' => $batchIds
            ]
        );

        $response->assertExactJson([
            'message' => '拣货批次-' . $batchIds[3] . '-机器人作业创建中，请勿重复操作',
            'code' => 400,
        ]);
    }

    /**
     * batchSortWithRobot - 不是「分拣中状态」不支持创建机器人分拣
     * @test
     * @group Unit/Controllers
     */
    public function testBatchSortWithRobotBatchOutboundOrderNotSorting()
    {
        $warehouseId = 1;
        $batchIds = [];
        for ($j = 0; $j < 4; $j++) {
            /** @var OutboundOrderPickingBatch $batchOutboundOrder */
            $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create([
                'warehouse_id' => $warehouseId,
                'sort_with' => OutboundOrderPickingBatch::SORT_WITH_MANUAL,
                'batchable_type' => OutboundOrder::class,
            ]);
            $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTED;
            $batchOutboundOrder->save();
            $batchIds[] = $batchOutboundOrder->id;
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.batch-outbound-orders.batch-sort-with-robot'),
            [
                'batchIds' => $batchIds
            ]
        );

        $response->assertExactJson([
            'message' => '拣货批次-' . $batchIds[3] . '-不是「分拣中状态」不支持机创建器人分拣',
            'code' => 400,
        ]);
    }

    /**
     * batchSortWithRobot 大宗拣货创建机器人批次 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testBulkBatchSortWithRobotSuccess()
    {
        $warehouseId = 1;
        $batchIds = [];
        for ($j = 0; $j < 6; $j++) {
            /** @var OutboundOrderPickingBatch $batchOutboundOrder */
            $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
                'warehouse_id' => $warehouseId,
                'state' => OutboundOrderPickingBatch::STATE_SORTING,
                'batchable_type' => BulkOutboundOrder::class,
            ]);

            // mock 一个类型为「手动」的
            if (0 == $j) {
                $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_MANUAL;
            } else {
                $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
            }
            $batchOutboundOrder->save();

            $bulkCommodity = factory(Commodity::class)->create();
            $bulkOutbound = factory(BulkOutboundOrder::class)->create([
                'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
                'order_type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
                'user_id' => $bulkCommodity->user_id,
                'shipping_channel_key' => 'ZIPTO_EXP',
                'warehouse_id' => $warehouseId,
                'stock_sufficiency' => true,
                'batch_id' => $batchOutboundOrder->id
            ]);
            $bulkOutbound->changeState(BulkOutboundOrder::STATE_SORTING);
            $delivery = factory(OutboundOrderDelivery::class)->create([
                'order_id' => $bulkOutbound->id
            ]);
            factory(OutboundOrderDeliveryBox::class)->create([
                'delivery_id' => $delivery->id,
                'label_image_url' => "label-image-url",
            ]);
            factory(OutboundOrderDeliveryItem::class)->create([
                'commodity_id' => $bulkCommodity->id,
                'count' => 1,
                'delivery_id' => $delivery->id,
            ]);

            $batchIds[] = $batchOutboundOrder->id;
        }

        $this->adminSignIn()->postJson(
            route('admin.batch-outbound-orders.batch-sort-with-robot'),
            [
                'batchIds' => $batchIds
            ]
        )->assertOk();

        $batchOutboundOrders = OutboundOrderPickingBatch::query()
            ->whereIn('id', $batchIds)
            ->where('batchable_type', BulkOutboundOrder::class)
            ->orderByDesc('id')
            ->get();

        /** @var OutboundOrderPickingBatch $batchOutboundOrder */
        foreach ($batchOutboundOrders as $batchOutboundOrder) {
            $this->newRobotCallback($batchOutboundOrder);
        }
    }
}
