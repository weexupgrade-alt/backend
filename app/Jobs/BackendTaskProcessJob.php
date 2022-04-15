<?php

namespace App\Jobs;

use App\Exceptions\LogicException;
use App\Helper;
use App\Services\BackendTask\BackendTaskService;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

class BackendTaskProcessJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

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
        Helper::WriteLog(BackendTaskService::$logFile, 'Process job Start: '.$this->taskId.'|'.$this->targetId);
        $service = BackendTaskService::makeFromExisted($this->taskId);
        $service->processJob($this->targetId);
    }

    /**
     * @param \Throwable $exception
     * @throws \Exception
     */
    public function failed(\Throwable $exception)
    {
        if ($exception instanceof LogicException) {
            $errMsg = $exception->getMessage() . '|' .$exception->getFile() . '|'. $exception->getLine();
        }else {
            $errMsg = str_limit($exception, 3000);
        }
        $errId = 'ERROR_'.$this->taskId.'_'.$this->targetId; //用来根据target来搜索错误日志，如果有投诉等需要的话.
        Helper::WriteLog(BackendTaskService::$logFile, 'Process job Failed: |'.$errId.'|'.$errMsg);
        $service = BackendTaskService::makeFromExisted($this->taskId);
        $service->dealFailedJobs($this->targetId, $exception);
        /*try {
            //$this->service->dealFailedJobs($this->targetId, $exception->getMessage());
            $service = BackendTaskService::makeFromExisted($this->taskId);
            $service->dealFailedJobs($this->targetId, $exception->getMessage());
        }catch (\Exception $dealException) {
            $dealExceptionMsg = str_limit($dealException, 3000);
            Helper::WriteLog(BackendTaskService::$logFile, 'dealFailedJobs Error: '.$this->taskId.'|'.$this->targetId.'| '.$dealExceptionMsg);
        }*/
    }
}
