<?php

namespace App\Console\Commands\Ones\Fixtures;

use App\BulkOutboundOrder;
use App\Helper;
use App\Models\HybridPickingOrderJobTask;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class CorrectHybridPickingOrderJobsStateWhichNotScanned extends Command
{
    protected $signature = 'ones:fixtures:correct-hybrid-picking-order-jobs-state-which-not-scanned';
    // @codingStandardsIgnoreLine
    protected $description = '修正机混合拣货未正确更新为已完成状态的作业和子任务「出库单已完成」';

    public function handle()
    {
        $query = HybridPickingOrderJobTask::query()
            ->where('state', HybridPickingOrderJobTask::STATE_SORTED)
            ->whereHasMorph('orderable', [OutboundOrder::class, BulkOutboundOrder::class], function (Builder $query) {
                $query->where('state', OutboundOrder::STATE_FINISHED);
            });


        $total = $query->count();
        $this->handelMsg("totalCount: {$total}");

        // 进度条
        $progressBar = $this->output->createProgressBar($total);
        $progressBar->start();
        $query->chunkById(100, function ($tasks) use ($progressBar) {
            foreach ($tasks as $task) {
                $task->state = HybridPickingOrderJobTask::STATE_COMPLETED;
                $task->save();

                // 更新作业为已扫描
                $task->job->state = HybridPickingOrderJobTask::STATE_COMPLETED;
                $task->job->save();

                // 检查作业所属批次的拣货作业是否全部完成
                /** @var OutboundOrderPickingBatch $batchOutboundOrder */
                $batchOutboundOrder = OutboundOrderPickingBatch::query()->find($task->job->batch_id);
                $batchOutboundOrder->checkIsHybridCompleted();

                $this->handelMsg("process task:{$task->id}, job:{$task->job->id}");
            }
            // 进度条
            $progressBar->advance(count($tasks));
        });

        $this->info("process done");
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('temp', 'correct-hybrid-order-job:' . $msg);
    }
}
