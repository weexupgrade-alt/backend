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

class PollAndUpdateTasks extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:backend-task-poll-and-update-tasks';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '定时轮询和更新异步任务';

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
     * @throws
     * @return mixed
     */
    public function handle()
    {
        $now = Carbon::now();
        // 超时强制结束
        $timeoutPoint = Carbon::parse($now)->subSeconds(BackendTaskService::$timeOutMaxRunTime);
        $shouldEndTasks = BackendTask::query()
            ->where('status', '!=', BackendTask::STATUS_ENDED)
            ->where('updated_at', '<', $timeoutPoint)
            ->limit(50)
            ->pluck('id');

        Helper::writeLog(BackendTaskService::$logFile, 'endAllByTimeout query:' . json_encode($shouldEndTasks->toArray()));
        foreach ($shouldEndTasks as $_taskId) {
            $lockKey = LockDefine::backendTaskEnded($_taskId);
            try {
                Cache::put($lockKey, 1, 240); //自己用cache来上锁
                // 从配置获取后台任务服务
                $service = BackendTaskService::makeFromExisted($_taskId);
                // 如果是excel导入导出任务，替换超时时间90min
                $maxRunTime = BackendTaskService::$timeOutMaxRunTime;

                if (!$service->canEndByTimeout($maxRunTime)) {
                    Helper::writeLog(BackendTaskService::$logFile, 'endAllByTimeout query:' . json_encode($shouldEndTasks->toArray()));
                    continue;
                } // 增加子类控制可能性
                if ($_taskId) {
                    $info = BackendTask::findOrFail($_taskId);
                    # 异步任务取消 飞书通知
                    $msg = "**【异步任务超时取消】**\n" .
                        "- backend_task_id: `{$info->id}`\n" .
                        "- 任务类型: `{$info->type}`\n" .
                        "- 用户ID: `{$info->user_id}`\n" .
                        "- 当前进度: `{$info->progress_current} / {$info->progress_total}`\n" .
                        "- 任务开始时间: `{$info->started_at}`\n" .
                        "- 最后更新时间: `{$info->updated_at}`\n";
                    Feishu::sendNotifyText($msg, Feishu::LEVEL_ERROR, [Feishu::TAG_ASYNC]);
                }
                \DB::transaction(function () use ($service) {
                    $service->endAllByTimeout();
                });
                Cache::put($lockKey, 1, 3600 * 3); // 锁n个小时不释放。
            } catch (\Exception $e) {
                Cache::forget($lockKey);
                Helper::writeLog(BackendTaskService::$logFile, 'endAllByTimeout error:' . Helper::exceptionSimpleMsg($e));
            }
        }
        // 对很久以前的任务物理删除
        $deleteTimePoint = Carbon::parse($now)->subSeconds(3600 * 24 * 365);
        $forceDeleteTasks = BackendTask::query()
            ->where('status', '=', BackendTask::STATUS_ENDED)
            ->where('created_at', '<', $deleteTimePoint)
            ->get();
        foreach ($forceDeleteTasks as $_dTask) {
            Helper::writeLog(BackendTaskService::$logFile, 'force delete |' . json_encode($_dTask->getAttributes()));
            $_dTask->forceDelete();
        }
    }
}
