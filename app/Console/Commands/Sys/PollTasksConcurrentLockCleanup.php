<?php

namespace App\Console\Commands\Sys;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Helper;
use App\OutboundOrder;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\Global\SysLock\SimpleRoughLock;
use Illuminate\Console\Command;

class PollTasksConcurrentLockCleanup extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:backend-task-poll-tasks-concurrent-lock-cleanup';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '定时轮询检查完成批量确认出库单的锁定状态，清除锁定状态';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $runNingTasksId = BackendTaskService::getRunningTasks();
        if (empty($runNingTasksId)) {
            return true;
        }
        // 查询子任务是否已经完成的任务
        $shouldEndTasks = BackendTask::query()
            ->whereIn('id', $runNingTasksId)
            ->where('type', BTaskOutboundOrdersConfirm::TYPE)
            ->where('status', BackendTask::STATUS_ENDED)
            ->get(['id','targets']);
        // 清理该任务下所有子任务的 Redis 锁
        /** @var BackendTask $task */
        foreach ($shouldEndTasks as $task) {
            // 获取 key
            $_taskId = $task->targets;
            if (empty($_taskId)) {
                continue;
            }
            $_taskId = array_keys($_taskId);
            // 删除锁定
            foreach ($_taskId as $id) {
                SimpleRoughLock::delete(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $id);
                // 如果该子任务状态是确认中 则回滚，任务已完成但是状态还是已完成则认为该子任务异常
                $order = OutboundOrder::query()->decideTrashed()->find($id);
                if ($order && $order->state == OutboundOrder::STATE_CONFIRMING) {
                    if ($order->isBulkOrder()) {
                        $bulkOrder = BulkOutboundOrder::find($id);
                        $bulkOrder->runEvent('cancel_confirm');
                    } else {
                        $order->runEvent('cancel_confirming');
                    }
                }
            }
            if (isset($task->id)) {
                // 清理完成后，删除该任务的 Redis 记录
                BackendTaskService::unmarkRunning($task->id);
            }
        }
        Helper::writeLog(
            BackendTaskService::$logFile,
            'PollTasksConcurrentLockCleanup delete:' . json_encode($shouldEndTasks->toArray())
        );
        return true;
    }
}
