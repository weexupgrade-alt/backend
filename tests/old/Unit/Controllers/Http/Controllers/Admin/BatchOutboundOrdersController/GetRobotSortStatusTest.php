<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\OutboundOrderPickingBatch;

class GetRobotSortStatusTest extends RobotTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * getRobotSortStatus - 指定作业 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testGetRobotSortStatusSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);

        $batchOutboundOrder->refresh();
        $response = $this->adminSignIn()->get(
            route('admin.batch-outbound-orders.get-robot-sort-status', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertOk();
    }

    /**
     * getRobotSortStatus - 批次不存在
     * @test
     * @group Unit/Controllers
     */
    public function testGetRobotSortStatusBatchOutboundOrderNotFound()
    {
        $response = $this->adminSignIn()->get(
            route('admin.batch-outbound-orders.get-robot-sort-status', [
                'id' => \random_int(1, 100)
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不存在',
            'code' => 400,
        ]);
    }

    /**
     * getRobotSortStatus - 不是「机器人拣货」不支持该查询
     * @test
     * @group Unit/Controllers
     */
    public function testGetRobotSortStatusBatchOutboundOrderNotSortWithRobot()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTING;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_MANUAL;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->get(
            route('admin.batch-outbound-orders.get-robot-sort-status', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「机器人拣货」不支持该查询',
            'code' => 400,
        ]);
    }
}
