<?php

namespace App\Console\Commands\Ones\Release\HybridPicking;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class ChangeHybridPickingOrderJobsState extends Command
{
    protected $signature = 'ones:release:hybrid-picking-order-jobs:change-state {--save=0}';

    protected $description = '发布脚本，修改混合拣货作业状态';

    public function handle()
    {
        $this->info('开始进行处理');
        $save = boolval($this->option('save'));

        // CREATED 状态的拣货作业，修改为 WAITING_FOR_PICKING 状态
        $this->info('开始处理 CREATED 状态的拣货作业');
        $createdJobs = HybridPickingOrderJob::query()
            ->where('state', 'CREATED')
            ->get();

        if ($createdJobs->isNotEmpty()) {
            $this->info("共有{$createdJobs->count()}条 CREATED 状态的拣货作业");
            /** @var HybridPickingOrderJob $createdJob */
            foreach ($createdJobs as $createdJob) {
                $this->info("修改拣货作业 {$createdJob->id} 状态为 WAITING_FOR_PICKING");
                if ($save) {
                    $createdJob->state = HybridPickingOrderJob::STATE_WAITING_FOR_PICKING;
                    $createdJob->save();
                }
            }
        }


        // FAILED 状态的拣货作业，修改为 WAITING_FOR_MANUAL 状态
        $this->info('开始处理 FAILED 状态的拣货作业');
        $failedJobs = HybridPickingOrderJob::query()
            ->where('state', 'FAILED')
            ->get();

        if ($failedJobs->isNotEmpty()) {
            $this->info("共有{$failedJobs->count()}条 FAILED 状态的拣货作业");
            /** @var HybridPickingOrderJob $failedJob */
            foreach ($failedJobs as $failedJob) {
                $this->info("修改拣货作业 {$failedJob->id} 状态为 WAITING_FOR_MANUAL");
                if ($save) {
                    $failedJob->state = HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL;
                    $failedJob->save();
                }
            }
        }

        // SORTED 状态的拣货作业，修改为 WAITING_FOR_OUTBOUND 状态
        $this->info('开始处理 SORTED 状态的拣货作业');
        $sortedJobs = HybridPickingOrderJob::query()
            ->where('state', 'SORTED')
            ->get();

        if ($sortedJobs->isNotEmpty()) {
            $this->info("共有{$sortedJobs->count()}条 SORTED 状态的拣货作业");
            /** @var HybridPickingOrderJob $sortedJob */
            foreach ($sortedJobs as $sortedJob) {
                $this->info("修改拣货作业 {$sortedJob->id} 状态为 WAITING_FOR_OUTBOUND");
                if ($save) {
                    $sortedJob->state = HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND;
                    $sortedJob->save();
                }
            }
        }

        // PROCESSING 状态的拣货作业，修改为 PICKING WAITING_FOR_RESORT RESORTING 状态
        // 如果作业类型为 single
        // 那么 job = PROCESSING 就是 PICKING
        // 如果作业类型为 standard 且  job = PROCESSING
        //      Task 如果存在 PROCESSING ，此时 job = PICKING 拣货中
        //      如果没有任何 PROCESSING 的 Task ，此时的 job 如果没有 resort_wall_cell 就是 WAITING_FOR_RESORT 等待二次分拣，如果有 resort_wall_cell 那就是 RESORTING 二次分拣中
        $this->info('开始处理 PROCESSING 状态的拣货作业');
        $processingJobs = HybridPickingOrderJob::query()
            ->where('state', 'PROCESSING')
            ->get();

        if ($processingJobs->isNotEmpty()) {
            $this->info("共有{$processingJobs->count()}条 PROCESSING 状态的拣货作业");
            /** @var HybridPickingOrderJob $processingJob */
            foreach ($processingJobs as $processingJob) {
                if (HybridPickingOrderJob::JOB_METHOD_SINGLE == $processingJob->job_method) {
                    $this->info("拣货作业 {$processingJob->id} 作业类型为 single");
                    $this->info("修改拣货作业 {$processingJob->id} 状态为 PICKING");
                    $processingJob->state = HybridPickingOrderJob::STATE_PICKING;
                } elseif (HybridPickingOrderJob::JOB_METHOD_STANDARD == $processingJob->job_method) {
                    $this->info("拣货作业 {$processingJob->id} 作业类型为 standard");
                    if (
                        $processingJob->tasks()
                            ->withoutTrashed()
                            ->where('state', HybridPickingOrderJobTask::STATE_PROCESSING)
                            ->count() > 0
                    ) {
                        $this->info("拣货作业 {$processingJob->id} 存在 PROCESSING 状态的子任务");
                        $this->info("修改拣货作业 {$processingJob->id} 状态为 PICKING");
                        $processingJob->state = HybridPickingOrderJob::STATE_PICKING;
                    } else {
                        if (empty($processingJob->resort_wall_cell)) {
                            $this->info("拣货作业 {$processingJob->id} 不存在 resort_wall_cell ，状态为 WAITING_FOR_RESORT");
                            $processingJob->state = HybridPickingOrderJob::STATE_WAITING_FOR_RESORT;
                        } else {
                            $this->info("拣货作业 {$processingJob->id} 存在 resort_wall_cell ，状态为 RESORTING");
                            $processingJob->state = HybridPickingOrderJob::STATE_RESORTING;
                        }
                    }
                }

                if ($save) {
                    $processingJob->save();
                }
            }
        }

        $this->info('处理完成');
    }
}
// @codingStandardsIgnoreEnd
