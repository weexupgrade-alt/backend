<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\Models\RobotOrderJob;
use App\OutboundOrderPickingBatch;

class RemoveOrderFromRobotSortTest extends RobotTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * removeRobotSort - 指定作业 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testRemoveRobotSortSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);

        $batchOutboundOrder->refresh();

        foreach ($batchOutboundOrder->robotOrderJobs as $key => $robotOrderJob) {
            if (0 == $key % 2) {
                $robotOrderJob->state = RobotOrderJob::STATE_FAILED;
            } elseif (0 == $key % 3) {
                $robotOrderJob->state = RobotOrderJob::STATE_CANCELED;
            } elseif (0 == $key % 5) {
                $robotOrderJob->state = RobotOrderJob::STATE_REJECT;
            }
            $robotOrderJob->save();
        }

        $batchOutboundOrder->refresh();
        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.remove-order-from-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => $batchOutboundOrder->robotOrderJobs()
                    ->whereIn('state', [RobotOrderJob::STATE_CANCELED, RobotOrderJob::STATE_FAILED, RobotOrderJob::STATE_REJECT])
                    ->pluck('id')
            ]
        );
        $response->assertOk();

        $batchOutboundOrder->refresh();
        $this->assertEquals(2, $batchOutboundOrder->orders()->count());
        $this->assertEquals(2, $batchOutboundOrder->robotOrderJobs()->count());
    }

    /**
     * removeRobotSort - 不指定作业 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testRemoveRobotSortNotSpecificSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);

        $batchOutboundOrder->refresh();

        foreach ($batchOutboundOrder->robotOrderJobs as $key => $robotOrderJob) {
            if (0 == $key % 2) {
                $robotOrderJob->state = RobotOrderJob::STATE_FAILED;
            } elseif (0 == $key % 3) {
                $robotOrderJob->state = RobotOrderJob::STATE_CANCELED;
            } elseif (0 == $key % 5) {
                $robotOrderJob->state = RobotOrderJob::STATE_REJECT;
            }
            $robotOrderJob->save();
        }

        $batchOutboundOrder->refresh();
        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.remove-order-from-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => []
            ]
        );
        $response->assertOk();

        $batchOutboundOrder->refresh();
        $this->assertEquals(2, $batchOutboundOrder->orders()->count());
        $this->assertEquals(2, $batchOutboundOrder->robotOrderJobs()->count());
    }

    /**
     * removeRobotSort - 没有需要移除的作业 - 失败
     * @test
     * @group Unit/Controllers
     */
    public function testRemoveRobotSortNotSpecificFail()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);

        $batchOutboundOrder->refresh();
        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.remove-order-from-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => []
            ]
        );

        $response->assertExactJson([
            'message' => '机器人作业ids-没有需要移除的作业',
            'code' => 400,
        ]);
    }

    /**
     * removeRobotSort - 批次状态不是 sorting
     * @test
     * @group Unit/Controllers
     */
    public function testRemoveRobotSortStateNotSorting()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTED;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.remove-order-from-robot-sort', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「分拣中状态」不支持移除',
            'code' => 400,
        ]);
    }

    /**
     * removeRobotSort - 批次不存在
     * @test
     * @group Unit/Controllers
     */
    public function testRemoveRobotSortBatchOutboundOrderNotFound()
    {
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.remove-order-from-robot-sort', [
                'id' => \random_int(1, 100)
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不存在',
            'code' => 400,
        ]);
    }

    /**
     * removeRobotSort - 不是「机器人拣货」不支持移除
     * @test
     * @group Unit/Controllers
     */
    public function testRemoveRobotSortBatchOutboundOrderNotSortWithRobot()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTING;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_MANUAL;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.remove-order-from-robot-sort', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「机器人拣货」不支持移除',
            'code' => 400,
        ]);
    }

    /**
     * removeRobotSort - 作业不是 FAILED  或 CANCELED 状态
     * @test
     * @group Unit/Controllers
     */
    public function testRemoveRobotSortOrderJobNotHoldOrProcessing()
    {
        $batchOutboundOrder = $this->sortWithRobot();

        $batchOutboundOrder->refresh();
        $orderJobIds = $batchOutboundOrder->robotOrderJobs()
            ->orderBy('id')
            ->pluck('id');

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.remove-order-from-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => $orderJobIds
            ]
        );

        $response->assertExactJson([
            'message' => '机器人作业-' . $orderJobIds[0] . '-不是「已取消」、「被拒绝」或「失败」状态不支持移除',
            'code' => 400,
        ]);
    }
}
