<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\BatchOutboundOrder;
use App\Models\RobotOrderJob;
use App\OutboundOrder;
use App\Warehouse;
use Illuminate\Support\Facades\Cache;

class BatchSortWithRobotTest extends RobotTestCase
{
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
            /** @var BatchOutboundOrder $batchOutboundOrder */
            $batchOutboundOrder = \factory(BatchOutboundOrder::class)->create([
                'warehouse_id' => $warehouseId,
                'state' => BatchOutboundOrder::STATE_SORTING,
                'batchable_type' => OutboundOrder::class,
            ]);

            // mock 一个类型为「手动」的
            if (0 == $j) {
                $batchOutboundOrder->sort_with = BatchOutboundOrder::SORT_WITH_MANUAL;
            } else {
                $batchOutboundOrder->sort_with = BatchOutboundOrder::SORT_WITH_ROBOT;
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

        $batchOutboundOrders = BatchOutboundOrder::query()
            ->whereIn('id', $batchIds)
            ->where('batchable_type', OutboundOrder::class)
            ->orderByDesc('id')
            ->get();

        /** @var BatchOutboundOrder $batchOutboundOrder */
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
            /** @var BatchOutboundOrder $batchOutboundOrder */
            $batchOutboundOrder = \factory(BatchOutboundOrder::class)->create([
                'warehouse_id' => $warehouseId,
                'sort_with' => BatchOutboundOrder::SORT_WITH_MANUAL,
                'batchable_type' => OutboundOrder::class,
            ]);
            $batchOutboundOrder->state = BatchOutboundOrder::STATE_SORTED;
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
            /** @var BatchOutboundOrder $batchOutboundOrder */
            $batchOutboundOrder = \factory(BatchOutboundOrder::class)->create([
                'warehouse_id' => $warehouseId,
                'sort_with' => BatchOutboundOrder::SORT_WITH_MANUAL,
                'batchable_type' => OutboundOrder::class,
            ]);
            $batchOutboundOrder->state = BatchOutboundOrder::STATE_SORTED;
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
            /** @var BatchOutboundOrder $batchOutboundOrder */
            $batchOutboundOrder = \factory(BatchOutboundOrder::class)->create([
                'warehouse_id' => $warehouseId,
                'sort_with' => BatchOutboundOrder::SORT_WITH_MANUAL,
                'batchable_type' => OutboundOrder::class,
            ]);
            $batchOutboundOrder->state = BatchOutboundOrder::STATE_SORTED;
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
     * batchSortWithRobot - 不是「纯流通区拣货」不支持创建机器人分拣
     * @test
     * @group Unit/Controllers
     */
    public function testBatchSortWithRobotBatchOutboundOrderNotSortAreaRack()
    {
        $warehouseId = 1;
        $batchIds = [];
        for ($j = 0; $j < 4; $j++) {
            /** @var BatchOutboundOrder $batchOutboundOrder */
            $batchOutboundOrder = \factory(BatchOutboundOrder::class)->create([
                'warehouse_id' => $warehouseId,
                'sort_with' => BatchOutboundOrder::SORT_WITH_MANUAL,
                'batchable_type' => OutboundOrder::class,
            ]);
            $batchOutboundOrder->state = BatchOutboundOrder::STATE_SORTING;
            $batchOutboundOrder->sort_area = BatchOutboundOrder::SORT_AREA_MIX;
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
            'message' => '拣货批次-' . $batchIds[3] . '-不是「纯流通区拣货」不支持创建机器人分拣',
            'code' => 400,
        ]);
    }
}
