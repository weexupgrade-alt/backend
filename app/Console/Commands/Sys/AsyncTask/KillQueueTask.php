<?php

namespace App\Console\Commands\Sys\AsyncTask;

use App\BackendTask;
use App\Services\Business\BackendTask\BackendTaskService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
// phpcs:ignoreFile
class KillQueueTask extends Command
{
    protected $signature = 'queue:kill-task {uuid}';

    protected $description = '本命令用于仅处理异常状态 backend_task 任务';

    public function handle()
    {
        $uuid = $this->argument('uuid');// 任务ID
        if ($uuid) {
             $this->updateBackendTask($uuid);// todo 先仅处理异常状态 backend_task 表，后续考虑进程 kill
             $this->info("已处理  backend_task 表任务 {$uuid}");
        }
        return true;
    }

    /**
     * 更新 backend_task 状态
     */
    protected function updateBackendTask($uuid): void
    {
        try {
            if (isset($uuid)) {
                if (!BackendTask::query()->find($uuid)) {
                    $this->error("任务不存在，请检查任务ID");
                    exit;
                }
                $service = BackendTaskService::makeFromExisted($uuid);
                DB::transaction(function () use ($service) {
                    $service->endAllByTimeout();
                });
            } else {
                if (is_null($uuid)) {
                    $this->error("任务未包含 taskId，无法更新 backend_task 表");
                    exit;
                }
            }
        } catch (\Throwable $e) {
            $this->error("更新子任务状态失败: " . $e->getMessage());
        }
    }
}
