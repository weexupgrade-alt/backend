<?php

namespace App\Console\Commands\Sys;

use App\BackendTask;
use App\Helper;
use App\OutboundOrder;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

// @codingStandardsIgnoreStart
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
    protected $description = '定时轮询检查完成批量确认出库单的锁定状态，清除锁定状态';  // @codingStandardsIgnoreLine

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
            ->get(['id', 'targets']);
        // 清理该任务下所有子任务的 Redis 锁
        /** @var BackendTask $task */
        foreach ($shouldEndTasks as $task) {
            // 获取 key
            $_taskId = $task->targets;
            if (empty($_taskId)) {
                continue;
            }
            try {
                DB::transaction(function () use ($_taskId, $task) {
                    // 删除锁定
                    foreach ($_taskId as $orderId => $orderTaskInfo) {
                        try {
                            SimpleRoughLock::delete(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $orderId);
                            // 如果该子任务状态是确认中 则回滚，异步任务异常则跳过
                            if (!isset($orderTaskInfo['status']) || $orderTaskInfo['status'] == 500) {
                                continue; // 跳过
                            }
                            $key = "outbound_order:{$orderId}:confirm_at";
                            if (Redis::get($key)) {// 判断确认出库单 热 key 是否存在
                                continue;// 跳过
                            }
                            $order = OutboundOrder::query()->decideTrashed()->find($orderId);
                            if ($order && $order->state == OutboundOrder::STATE_CONFIRMING) {
                                $order->runEvent('cancel_confirm');
                            }
                        } catch (\Throwable $e) {
                            Helper::writeLog(
                                BackendTaskService::$logFile,
                                'PollTasksConcurrentLockCleanup delete error: ' . $e->getMessage()
                            );
                            continue;
                        }
                    }
                    if (isset($task->id)) {
                        // 清理完成后，删除该任务的 Redis 记录
                        BackendTaskService::unmarkRunning($task->id);
                    }
                });
            } catch (\Throwable $e) {
                Helper::writeLog(
                    BackendTaskService::$logFile,
                    'PollTasksConcurrentLockCleanup delete error: ' . $e->getMessage()
                );
                continue;
            }
        }
        Helper::writeLog(
            BackendTaskService::$logFile,
            'PollTasksConcurrentLockCleanup delete:' . json_encode($shouldEndTasks->toArray())
        );
        return true;
    }
}
// @codingStandardsIgnoreEnd
