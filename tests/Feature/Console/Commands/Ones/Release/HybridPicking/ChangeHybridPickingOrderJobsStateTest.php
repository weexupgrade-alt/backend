<?php

namespace Tests\Feature\Console\Commands\Ones\Release\SupportTickets;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use Illuminate\Console\Command;
use Tests\FeatureTestCase;

class ChangeHybridPickingOrderJobsStateTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    public function testHandleWhenExecuteCommandAndSaveSuccess()
    {
        // 准备数据
        // 准备 3 条 CREATED 状态的拣货作业
        $createdJobs = factory(HybridPickingOrderJob::class, 3)->create([
            'state' => 'CREATED',
        ]);

        // 准备 3 条 FAILED 状态的拣货作业
        $failedJobs = factory(HybridPickingOrderJob::class, 3)->create([
            'state' => 'FAILED',
        ]);

        // 准备 3 条 SORTED 状态的拣货作业
        $sortedJobs = factory(HybridPickingOrderJob::class, 3)->create([
            'state' => 'SORTED',
        ]);

        // 准备处理中的 single 拣货作业
        $singleJob = factory(HybridPickingOrderJob::class)->create([
            'state' => 'PROCESSING',
            'job_method' => HybridPickingOrderJob::JOB_METHOD_SINGLE
        ]);

        // 准备处理中的 standard 有进行中的子任务的拣货作业
        $standardJob = factory(HybridPickingOrderJob::class)->create([
            'state' => 'PROCESSING',
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD
        ]);

        factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $standardJob->id,
            'state' => HybridPickingOrderJobTask::STATE_PROCESSING,
        ]);

        // 准备处理中的 standard 没有进行中的子任务且不存在分拣墙的作业
        $standardJobWithOutWallCell = factory(HybridPickingOrderJob::class)->create([
            'state' => 'PROCESSING',
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'resort_wall_cell' => null,
        ]);

        // 准备处理中的 standard 没有进行中的子任务且存在分拣墙的作业
        $standardJobWithWallCell = factory(HybridPickingOrderJob::class)->create([
            'state' => 'PROCESSING',
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'resort_wall_cell' => 'W-10-10',
        ]);


        // 运行命令
        $this->artisan('ones:release:hybrid-picking-order-jobs:change-state')
            ->assertExitCode(Command::SUCCESS);

        foreach ($createdJobs as $createdJob) {
            $this->assertEquals('CREATED', $createdJob->fresh()->state);
        }

        foreach ($failedJobs as $failedJob) {
            $this->assertEquals('FAILED', $failedJob->fresh()->state);
        }

        foreach ($sortedJobs as $sortedJob) {
            $this->assertEquals('SORTED', $sortedJob->fresh()->state);
        }

        $this->assertEquals('PROCESSING', $singleJob->fresh()->state);
        $this->assertEquals('PROCESSING', $standardJob->fresh()->state);
        $this->assertEquals('PROCESSING', $standardJobWithOutWallCell->fresh()->state);
        $this->assertEquals('PROCESSING', $standardJobWithWallCell->fresh()->state);

        $this->artisan('ones:release:hybrid-picking-order-jobs:change-state --save=1')
            ->assertExitCode(Command::SUCCESS);

        foreach ($createdJobs as $createdJob) {
            $this->assertEquals(HybridPickingOrderJob::STATE_WAITING_FOR_PICKING, $createdJob->fresh()->state);
        }

        foreach ($failedJobs as $failedJob) {
            $this->assertEquals(HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL, $failedJob->fresh()->state);
        }

        foreach ($sortedJobs as $sortedJob) {
            $this->assertEquals(HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND, $sortedJob->fresh()->state);
        }

        $this->assertEquals(HybridPickingOrderJob::STATE_PICKING, $singleJob->fresh()->state);
        $this->assertEquals(HybridPickingOrderJob::STATE_PICKING, $standardJob->fresh()->state);
        $this->assertEquals(HybridPickingOrderJob::STATE_WAITING_FOR_RESORT, $standardJobWithOutWallCell->fresh()->state);
        $this->assertEquals(HybridPickingOrderJob::STATE_RESORTING, $standardJobWithWallCell->fresh()->state);
    }
}
