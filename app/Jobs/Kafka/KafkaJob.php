<?php

namespace App\Jobs\Kafka;

use App\BackendTask;
use Carbon\Carbon;
use App\Exceptions\LogicException;

abstract class KafkaJob
{
    public $data;
    abstract public function handle();
    public function handleBackendTask()
    {

        $log = self::class;

        $taskHash = $this->data->taskHash;

        $task = BackendTask::query()->whereJsonContains('params', ['taskHash' => $taskHash])->first();

        if (!$task) {
            $log .= 'task not found, data :' . json_encode($this->data);
            \App\Helper::writeLog("kafka_errors", $log);
            throw new LogicException($log, 400);
        }

        $task->params = $this->data;
        $task->progress_current = $task->succeed_num = count($this->data->fileUrls);
        $task->status = BackendTask::STATUS_ENDED;
        $task->ended_at = (string) Carbon::now();
        $task->save();

        $log .= 'task handled , data :' . json_encode($this->data);
        \App\Helper::writeLog("kafka_jobs", $log);
    }
}
