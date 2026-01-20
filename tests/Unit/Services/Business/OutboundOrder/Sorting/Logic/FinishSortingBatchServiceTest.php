<?php

namespace Tests\Unit\Services\Business\OutboundOrder\Sorting\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\HybridPickingOrderJob;
use App\Models\RobotOrderJob;
use App\OutboundOrderPickingBatch;
use App\Services\Business\OutboundOrder\Sorting\Logic\FinishSortingBatchService;
use Tests\TestCase;

class FinishSortingBatchServiceTest extends TestCase
{
    public function testMethodHandleManualSuccess()
    {
        $batch = $this->createBatchForFinish(OutboundOrderPickingBatch::SORT_WITH_MANUAL);

        $service = new FinishSortingBatchService([
            'id' => $batch->id,
        ]);

        $result = $service->handle();

        $batch = $batch->refresh();
        $this->assertSame(OutboundOrderPickingBatch::STATE_SORTED, $batch->state);
        $this->assertSame($batch->id, $result->id);
    }

    public function testMethodHandleRobotWhenUnfinishedJobs()
    {
        $batch = $this->createBatchForFinish(OutboundOrderPickingBatch::SORT_WITH_ROBOT);
        factory(RobotOrderJob::class)->create([
            'batch_id' => $batch->id,
            'state' => RobotOrderJob::STATE_PROCESSING,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('batch-outbound-orders.finish.robot-unfinished-jobs'));

        (new FinishSortingBatchService([
            'id' => $batch->id,
        ]))->handle();
    }

    public function testMethodHandleHybridWhenUnfinishedJobs()
    {
        $batch = $this->createBatchForFinish(OutboundOrderPickingBatch::SORT_WITH_HYBRID);
        factory(HybridPickingOrderJob::class)->create([
            'batch_id' => $batch->id,
            'state' => HybridPickingOrderJob::STATE_PROCESSING,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('拣货类型为混合拣货且有未完成的作业，不能完成批次');

        (new FinishSortingBatchService([
            'id' => $batch->id,
        ]))->handle();
    }

    public function testMethodHandleWhenBatchNotExist()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('batch-outbound-orders.finish.batch-not-exist'));

        (new FinishSortingBatchService([
            'id' => 9999999,
        ]))->handle();
    }

    public function testMethodHandleWhenNotSortingState()
    {
        $batch = $this->createBatchForFinish(OutboundOrderPickingBatch::SORT_WITH_MANUAL);
        $batch->state = OutboundOrderPickingBatch::STATE_SORTED;
        $batch->save();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('state-machine.run-event.cant-run-event', [
            'name' => 'finish_sort',
            'state' => $batch->state,
        ]));

        (new FinishSortingBatchService([
            'id' => $batch->id,
        ]))->handle();
    }

    private function createBatchForFinish(string $sortWith): OutboundOrderPickingBatch
    {
        /** @var OutboundOrderPickingBatch $batch */
        $batch = factory(OutboundOrderPickingBatch::class)->create();
        $batch->sort_with = $sortWith;
        $batch->state = OutboundOrderPickingBatch::STATE_SORTING;
        $batch->robot_completed = false;
        $batch->hybrid_completed = false;
        $batch->save();

        return $batch;
    }
}
