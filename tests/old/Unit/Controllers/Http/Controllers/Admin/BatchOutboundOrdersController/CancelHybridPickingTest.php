<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobEventLog;
use App\Models\HybridPickingOrderJobPicking;
use App\Models\HybridPickingOrderJobTask;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;

class CancelHybridPickingTest extends HybridPickingTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * cancelHybridPicking - 指定作业 - 从 PROCESSING 取消 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testCancelHybridPickingSuccess()
    {
        $batchOutboundOrder = $this->sortWithHybrid();
        $this->toteInDuctSuccess($batchOutboundOrder);

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.cancel-hybrid-picking', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'hybridPickingJobIds' => $batchOutboundOrder->hybridPickingOrderJobs()->pluck('id')
            ]
        );
        $response->assertOk();

        $batchOutboundOrder->refresh();
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $this->assertEquals(HybridPickingOrderJob::STATE_CANCELED, $orderJob->state);
            // 断言日志是否存在
            $this->assertTrue(HybridPickingOrderJobEventLog::query()
                ->where('jobable_id', $orderJob->id)
                ->where('jobable_type', HybridPickingOrderJob::class)
                ->where('event_name', 'CANCEL')
                ->exists());

            // 断言子任务是否取消
            foreach ($orderJob->tasks as $orderJobTask) {
                $this->assertEquals(HybridPickingOrderJobTask::STATE_CANCELED, $orderJobTask->state);
            }

            $outboundOrder = $orderJobTask->orderable;
            // 断言订单是否退回到「等待分拣」
            $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $outboundOrder->refresh()->state);
        }
    }

    /**
     * cancelHybridPicking - 指定作业 - 从 CREATED 取消 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testCancelHybridPickingFromAcceptSuccess()
    {
        $batchOutboundOrder = $this->sortWithHybrid();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.cancel-hybrid-picking', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'hybridPickingJobIds' => $batchOutboundOrder->hybridPickingOrderJobs()->pluck('id')
            ]
        );
        $response->assertOk();

        $batchOutboundOrder->refresh();
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $this->assertEquals(HybridPickingOrderJob::STATE_CANCELED, $orderJob->state);
            // 断言日志是否存在
            $this->assertTrue(HybridPickingOrderJobEventLog::query()
                ->where('jobable_id', $orderJob->id)
                ->where('jobable_type', HybridPickingOrderJob::class)
                ->where('event_name', 'CANCEL')
                ->exists());
        }
    }

    /**
     * cancelHybridPicking - 不指定作业 - 从 PROCESSING - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testCancelHybridPickingNotSpecifyJobSuccess()
    {
        $batchOutboundOrder = $this->sortWithHybrid();
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.cancel-hybrid-picking', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'hybridPickingJobIds' => []
            ]
        );

        $response->assertOk();

        $batchOutboundOrder->refresh();
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $this->assertEquals(HybridPickingOrderJob::STATE_CANCELED, $orderJob->state);
            // 断言日志是否存在
            $this->assertTrue(HybridPickingOrderJobEventLog::query()
                ->where('jobable_id', $orderJob->id)
                ->where('jobable_type', HybridPickingOrderJob::class)
                ->where('event_name', 'CANCEL')
                ->exists());
        }
    }

    /**
     * cancelHybridPicking - 不指定作业 - 没有可取消的作业 - failed
     * @test
     * @group Unit/Controllers
     */
    public function testCancelHybridPickingWhenNotSpecifyJobAndHaveNoCanCancelJobsFailed()
    {
        $batchOutboundOrder = $this->sortWithHybrid();
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        $batchOutboundOrder->hybridPickingOrderJobs()->update([
            'state' => HybridPickingOrderJob::STATE_CANCELED,
        ]);

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.cancel-hybrid-picking', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'hybridPickingJobIds' => []
            ]
        );

        $response->assertExactJson([
            'message' => '该批次没有可取消的作业',
            'code' => 400,
        ]);
    }

    /**
     * cancelHybridPicking - 批次状态不是 sorting
     * @test
     * @group Unit/Controllers
     */
    public function testCancelHybridPickingStateNotSorting()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTED;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_HYBRID;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.cancel-hybrid-picking', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「分拣中状态」不支持取消',
            'code' => 400,
        ]);
    }

    /**
     * cancelHybridPicking - 批次不存在
     * @test
     * @group Unit/Controllers
     */
    public function testCancelHybridPickingBatchOutboundOrderNotFound()
    {
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.cancel-hybrid-picking', [
                'id' => \random_int(1, 100)
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不存在',
            'code' => 400,
        ]);
    }

    /**
     * cancelHybridPicking - 不是「混合拣货」不支持取消
     * @test
     * @group Unit/Controllers
     */
    public function testCancelHybridPickingBatchOutboundOrderNotSortWithHybrid()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTING;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_MANUAL;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.cancel-hybrid-picking', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「混合拣货」不支持取消',
            'code' => 400,
        ]);
    }

    /**
     * cancelHybridPicking - 作业不是 PROCESSING,CREATED 状态
     * @test
     * @group Unit/Controllers
     */
    public function testCancelHybridPickingOrderJobProcessingOrCreated()
    {
        $batchOutboundOrder = $this->sortWithHybrid();

        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $orderJob->state = HybridPickingOrderJob::STATE_COMPLETED;
            $orderJob->save();
        }

        $orderJobIds = $batchOutboundOrder->hybridPickingOrderJobs()
            ->orderBy('id')
            ->pluck('id');

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.cancel-hybrid-picking', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'hybridPickingJobIds' => $orderJobIds
            ]
        );

        $response->assertExactJson([
            'message' => '混合拣货作业-' . $orderJobIds[0] . '-不是「已创建」或「处理中」状态不支持取消',
            'code' => 400,
        ]);
    }

    /**
     * cancelHybridPicking - 已收到 pickcomplete 回调的作业不支持取消
     * @test
     * @group Unit/Controllers
     */
    public function testCancelHybridPickingOrderJobHadPicked()
    {
        $batchOutboundOrder = $this->sortWithHybrid();
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        $orderJobIds = $batchOutboundOrder->hybridPickingOrderJobs()
            ->orderBy('id')
            ->pluck('id');

            \factory(HybridPickingOrderJobPicking::class)->create([
                'job_id' => $orderJobIds[0]
            ]);

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.cancel-hybrid-picking', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'hybridPickingJobIds' => $orderJobIds
            ]
        );

        $response->assertExactJson([
            'message' => '混合拣货作业-' . $orderJobIds[0] . '-已收到 PICKCOMPLETE 处理，不支持取消',
            'code' => 400,
        ]);
    }
}
