<?php

namespace App\Jobs;

use App\BackendTask;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Global\SysLock\LockDefine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class BackendTaskProcessJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    protected $taskId;

    protected $targetId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($taskId, $targetId)
    {
        $this->taskId = $taskId;
        $this->targetId = $targetId;
    }

    /**
     * Execute the job.
     * @throws
     * @return void
     */
    public function handle()
    {
        Helper::WriteLog(BackendTaskService::$logFile, 'Process job Start: ' . $this->taskId . '|' . $this->targetId);
        $taskId = $this->taskId;
        $targetId = $this->targetId;

        if (Cache::has(LockDefine::backendTaskEnded($taskId))) {
            Helper::WriteLog(BackendTaskService::$logFile, 'Process job Quit by lock: ' . $taskId . '|' . $targetId);
            return;
        }

        $service = BackendTaskService::makeFromExisted($taskId);
        //$details = $service->getDetails(false); 原有写法 获取所有字段
        // 只获取必要的字段
        $details = BackendTask::query()->where('id', $taskId)->select(['params'])->first()->toArray();
        if (isset($details['params']['request_audit']) && !empty($details['params']['request_audit'])) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($details['params']['request_audit'], true);
        }
        $service->processJob($targetId);
    }

    /**
     * @param \Throwable $exception
     * @throws \Exception
     */
    public function failed(\Throwable $exception)
    {
        if ($exception instanceof LogicException) {
            $errMsg = $exception->getMessage() . '|' . $exception->getFile() . '|' . $exception->getLine();
        } else {
            $errMsg = str_limit($exception, 3000);
        }
        $errId = 'ERROR_' . $this->taskId . '_' . $this->targetId; //用来根据target来搜索错误日志，如果有投诉等需要的话.
        Helper::WriteLog(BackendTaskService::$logFile, 'Process job Failed: |' . $errId . '|' . $errMsg);
        $service = BackendTaskService::makeFromExisted($this->taskId);
        $service->dealFailedJobs($this->targetId, $exception);
    }
}
