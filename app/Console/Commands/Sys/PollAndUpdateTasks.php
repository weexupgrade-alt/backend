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
        $timeoutPoint = Carbon::parse($now)->subSeconds(BackendTaskService::$maxRunTime);
        $shouldEndTasks = BackendTask::query()
            ->where('status', '!=', BackendTask::STATUS_ENDED)
            ->where('created_at', '<', $timeoutPoint)
            ->limit(50)
            ->pluck('id');

        // excel 导入导出任务超时强制结束
        $excelTimeoutPoint = Carbon::parse($now)->subSeconds(BackendTaskService::$excelMaxRunTime);
        // excel 导入导出任务类型集合
        $backendTaskTypes = config('backend_task.typeGroupsWriter');
        $excelShouldEndTasks = BackendTask::query()
            ->whereIn('type', $backendTaskTypes)
            ->where('status', '!=', BackendTask::STATUS_ENDED)
            ->where('created_at', '<', $excelTimeoutPoint)
            ->limit(50)
            ->pluck('id');
        $shouldEndTasks = $shouldEndTasks->merge($excelShouldEndTasks)->unique();

        Helper::writeLog(BackendTaskService::$logFile, 'endAllByTimeout query:' . json_encode($shouldEndTasks->toArray()));
        foreach ($shouldEndTasks as $_taskId) {
            $lockKey = LockDefine::backendTaskEnded($_taskId);
            try {
                Cache::put($lockKey, 1, 240); //自己用cache来上锁
                // 从配置获取后台任务服务
                $service = BackendTaskService::makeFromExisted($_taskId);
                // 如果是excel导入导出任务，替换超时时间90min
                $maxRunTime = BackendTaskService::$maxRunTime;
                if (in_array($_taskId, $excelShouldEndTasks->toArray())) {
                    $maxRunTime = BackendTaskService::$excelMaxRunTime;
                }
                if (!$service->canEndByTimeout($maxRunTime)) {
                    Helper::writeLog(BackendTaskService::$logFile, 'endAllByTimeout query:' . json_encode($shouldEndTasks->toArray()));
                    continue;
                } // 增加子类控制可能性

                \DB::transaction(function () use ($service) {
                    $service->endAllByTimeout();
                });
                if (in_array($_taskId, $excelShouldEndTasks->toArray())) {
                    # 异步任务取消 飞书通知
                    $msg = '导入导出任务超时取消：backend_task_id:' . $_taskId;
                    Feishu::sendNotifyText($msg, Feishu::LEVEL_ERROR);
                }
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
