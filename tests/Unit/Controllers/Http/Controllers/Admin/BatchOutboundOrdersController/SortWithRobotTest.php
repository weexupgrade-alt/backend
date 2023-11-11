<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\BatchOutboundOrder;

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
     * sortWithRobot - 不是「人工拣货」不支持创建机器人分拣
     * @test
     * @group Unit/Controllers
     */
    public function testSortWithRobotBatchOutboundOrderNotSortWithManual()
    {
        $batchOutboundOrder = \factory(BatchOutboundOrder::class)->create();
        $batchOutboundOrder->state = BatchOutboundOrder::STATE_SORTING;
        $batchOutboundOrder->sort_with = BatchOutboundOrder::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->post(
            route('admin.batch-outbound-orders.sort-with-robot', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「人工拣货」不支持创建机器人分拣',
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
