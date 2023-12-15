<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\BatchOutboundOrder;
use App\Models\RobotOrderJob;
use Illuminate\Support\Facades\Cache;

class SortWithRobotTest extends RobotTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * sortWithRobot - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testSortWithRobotSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder);
    }

    /**
     * 取消拣货批次 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testCancelBatchOutboundOrderSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);

        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.cancel', [
                'id' => $batchOutboundOrder->id
            ])
        );
        $response->assertOk();

        $batchOutboundOrder->refresh();

        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs()->withTrashed()->get() as $orderJob) {
            // 断言 orderJob 状态
            $this->assertEquals(RobotOrderJob::STATE_CANCELING_FROM_ACCEPT, $orderJob->state);
            $this->assertNotNull($orderJob->deleted_at);

            // 断言 task 状态
            foreach ($orderJob->tasks()->withTrashed()->get() as $orderJobTask) {
                $this->assertNotNull($orderJobTask->deleted_at);
            }
        }
    }

    /**
     * sortWithRobotHold - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testSortWithRobotHoldSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot(true);
        $this->newRobotCallback($batchOutboundOrder, true);
    }

    /**
     * sortWithRobot - 批次不存在
     * @test
     * @group Unit/Controllers
     */
    public function testSortWithRobotBatchOutboundOrderNotFound()
    {
        $response = $this->adminSignIn()->post(
            route('admin.batch-outbound-orders.sort-with-robot', [
                'id' => \random_int(1, 100)
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不存在',
            'code' => 400,
        ]);
    }

    /**
     * sortWithRobot - 已存在机器人作业
     * @test
     * @group Unit/Controllers
     */
    public function testSortWithRobotExistRobotJob()
    {
        $batchOutboundOrder = \factory(BatchOutboundOrder::class)->create();
        $batchOutboundOrder->state = BatchOutboundOrder::STATE_SORTED;
        $batchOutboundOrder->sort_with = BatchOutboundOrder::SORT_WITH_MANUAL;
        $batchOutboundOrder->save();
        \factory(RobotOrderJob::class)->create([
            'batch_id' => $batchOutboundOrder->id
        ]);
        $response = $this->adminSignIn()->post(
            route('admin.batch-outbound-orders.sort-with-robot', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次已存在机器人作业，请勿重复操作',
            'code' => 400,
        ]);
    }

    /**
     * sortWithRobot - 正在创建机器人作业
     * @test
     * @group Unit/Controllers
     */
    public function testSortWithRobotCreatingRobotJob()
    {
        $batchOutboundOrder = \factory(BatchOutboundOrder::class)->create();
        $batchOutboundOrder->state = BatchOutboundOrder::STATE_SORTED;
        $batchOutboundOrder->sort_with = BatchOutboundOrder::SORT_WITH_MANUAL;
        $batchOutboundOrder->save();

        // 模拟上锁
        Cache::put('batch_create_robot_job_' . $batchOutboundOrder->id, 1);

        $response = $this->adminSignIn()->post(
            route('admin.batch-outbound-orders.sort-with-robot', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次机器人作业创建中，请勿重复操作',
            'code' => 400,
        ]);
    }

    /**
     * sortWithRobot - 不是「分拣中状态」不支持创建机器人分拣
     * @test
     * @group Unit/Controllers
     */
    public function testSortWithRobotBatchOutboundOrderNotSorting()
    {
        $batchOutboundOrder = \factory(BatchOutboundOrder::class)->create();
        $batchOutboundOrder->state = BatchOutboundOrder::STATE_SORTED;
        $batchOutboundOrder->sort_with = BatchOutboundOrder::SORT_WITH_MANUAL;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->post(
            route('admin.batch-outbound-orders.sort-with-robot', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「分拣中状态」不支持创建机器人分拣',
            'code' => 400,
        ]);
    }

    /**
     * sortWithRobot - 不是「纯流通区拣货」不支持创建机器人分拣
     * @test
     * @group Unit/Controllers
     */
    public function testSortWithRobotBatchOutboundOrderNotSortAreaRack()
    {
        $batchOutboundOrder = \factory(BatchOutboundOrder::class)->create();
        $batchOutboundOrder->state = BatchOutboundOrder::STATE_SORTING;
        $batchOutboundOrder->sort_with = BatchOutboundOrder::SORT_WITH_MANUAL;
        $batchOutboundOrder->sort_area = BatchOutboundOrder::SORT_AREA_MIX;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->post(
            route('admin.batch-outbound-orders.sort-with-robot', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「纯流通区拣货」不支持创建机器人分拣',
            'code' => 400,
        ]);
    }
}
