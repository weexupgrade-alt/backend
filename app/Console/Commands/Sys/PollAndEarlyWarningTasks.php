<?php

namespace App\Console\Commands\Sys;

use App\BackendTask;
use App\Helper;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Global\SysLock\LockDefine;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class PollAndEarlyWarningTasks extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:backend-task-poll-early-warning-tasks';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '定时轮询和预警异步任务';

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
        $now = now();
        $timeoutPoint = $now->copy()->subSeconds(BackendTaskService::$warningTime);

        $shouldEndTasks = BackendTask::query()
            ->where('status', '!=', BackendTask::STATUS_ENDED)
            ->where('updated_at', '<', $timeoutPoint)
            ->pluck('id');

        Helper::writeLog(BackendTaskService::$logFile, 'PollAndEarlyWarningTasks query:' . json_encode($shouldEndTasks->toArray()));

        $allMsg = '';

        foreach ($shouldEndTasks as $_taskId) {
            $lockKey = LockDefine::backendTaskEarlyWarning($_taskId);
            $lock = Cache::lock($lockKey, 5);
            try {
                if ($lock->get()) {
                    $info = BackendTask::find($_taskId);
                    if (!$info) {
                        continue;
                    }

                    $msg = "- backend_task_id: `{$info->id}`\n" .
                        "  - 任务类型: `{$info->type}`\n" .
                        "  - 用户ID: `{$info->user_id}`\n" .
                        "  - 当前进度: `{$info->progress_current} / {$info->progress_total}`\n" .
                        "  - 任务开始时间: `{$info->started_at}`\n" .
                        "  - 最后更新时间: `{$info->updated_at}`\n";
                    $allMsg .= $msg . "\n";
                }
            } finally {
                Cache::lock($lockKey)->release();
            }
        }

        if ($allMsg) {
            $finalMsg = "**【异步任务超时预警！！！超时任务总数: `{$shouldEndTasks->count()}`】**\n\n" .
                "- 超时熔断时间: `{$timeoutPoint}`\n" .
                "- 当前时间: `{$now}`\n\n" .
                $allMsg;

            Feishu::sendNotifyText($finalMsg, Feishu::LEVEL_ERROR, [Feishu::TAG_ASYNC]);
        }

        Helper::writeLog(BackendTaskService::$logFile, 'PollAndEarlyWarningTasks end:' . json_encode($shouldEndTasks->toArray()));

        return true;
    }
}
