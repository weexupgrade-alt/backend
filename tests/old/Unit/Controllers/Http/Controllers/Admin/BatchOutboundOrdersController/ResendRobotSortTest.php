<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\Models\RobotOrderJob;
use App\OutboundOrderPickingBatch;

class ResendRobotSortTest extends RobotTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * resendRobotSort - 指定作业 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testResendRobotSortSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();

        // 作业改为推送中
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            $orderJob->state = RobotOrderJob::STATE_SENDING;
            $orderJob->save();
        }

        $batchOutboundOrder->refresh();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.resend-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => $batchOutboundOrder->robotOrderJobs()->pluck('id')
            ]
        );

        $response->assertOk();

        // 模拟回调
        $this->newRobotCallback($batchOutboundOrder, false, true);
    }

    /**
     * resendRobotSort - 不指定作业 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testResendRobotSortNotSpecifyJobSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();

        // 作业改为推送中
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            $orderJob->state = RobotOrderJob::STATE_SENDING;
            $orderJob->save();
        }

        $batchOutboundOrder->refresh();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.resend-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => []
            ]
        );

        $response->assertOk();

        // 模拟回调
        $this->newRobotCallback($batchOutboundOrder, false, true);
    }

    /**
     * resendRobotSort - 批次状态不是 sorting
     * @test
     * @group Unit/Controllers
     */
    public function testSortWithRobotStateNotSorting()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTED;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.resend-robot-sort', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「分拣中状态」不支持重新推送',
            'code' => 400,
        ]);
    }

    /**
     * resendRobotSort - 批次不存在
     * @test
     * @group Unit/Controllers
     */
    public function testResendRobotSortBatchOutboundOrderNotFound()
    {
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.resend-robot-sort', [
                'id' => \random_int(1, 100)
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不存在',
            'code' => 400,
        ]);
    }

    /**
     * resendRobotSort - 不是「机器人拣货」不支持重新推送
     * @test
     * @group Unit/Controllers
     */
    public function testResendRobotSortBatchOutboundOrderNotSortWithRobot()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTING;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_MANUAL;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.resend-robot-sort', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「机器人拣货」不支持重新推送',
            'code' => 400,
        ]);
    }

    /**
     * resendRobotSort - 作业不是 SENDING 状态
     * @test
     * @group Unit/Controllers
     */
    public function testResendRobotSortOrderJobNotProcessing()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder);

        $batchOutboundOrder->refresh();

        $orderJobIds = $batchOutboundOrder->robotOrderJobs()
                    ->where('state', RobotOrderJob::STATE_REJECT)
                    ->orderBy('id')
                    ->pluck('id');

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.resend-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => $orderJobIds
            ]
        );

        $response->assertExactJson([
            'message' => '机器人作业-' . $orderJobIds[0] . '-不是「推送中」状态不支持重新推送',
            'code' => 400,
        ]);
    }
}
