<?php

namespace App\Jobs;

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
     * @var BackendTaskService
     */
    protected $service;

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
        Helper::WriteLog(BackendTaskService::$logFile, 'Process job Start.');
        $this->service = BackendTaskService::makeFromExisted($this->taskId);
        $this->service->processJob($this->targetId);
    }

    public function failed(\Throwable $exception)
    {
        $errMsg = str_limit($exception, 3000);
        Helper::WriteLog(BackendTaskService::$logFile, 'Process job Failed | '.$errMsg);
        $this->service->dealFailedJobs($this->targetId, $exception->getMessage());
        //TODO 看看是否需要throw exception
    }
}
