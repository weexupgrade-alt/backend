<?php

namespace App\Services\Business\TaskHandlers;

use App\ImportTask;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * 任务处理装饰器 记录任务状态、完成消息和时间
 * Class HandlerDecorator
 * @package app\Services\TaskHandlers
 */
class HandlerDecorator extends BaseHandler
{
    /**
     * @var BaseHandler
     */
    private $handler;

    public function __construct(BaseHandler $handler)
    {
        $this->handler = $handler;
    }

    public function handle(ImportTask $task)
    {
        // 记录启动时间
        $task->started_at = now();
        $task->status = ImportTask::STATUS_PROCESSING;
        $task->terminate_message = '';
        $task->save();

        try {
            $this->handler->handle($task);
        } catch (\Exception $e) {
            Log::error($e);
            $task->terminate_message = $e->getMessage();
        }

        // 记录完成时间
        $task->status = ImportTask::STATUS_TERMINATED;
        $task->ended_at = now();

        if (empty($task->terminate_message)) {
            $task->terminate_message = 'success';
        }

        $task->save();

        // 删除文件
        Storage::disk('local')->delete($task->file_path);
    }
}
