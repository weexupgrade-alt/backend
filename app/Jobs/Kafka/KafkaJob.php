<?php

namespace App\Jobs\Kafka;

use App\BackendTask;
use App\Exceptions\LogicException;
use Carbon\Carbon;
use App\Helper;

abstract class KafkaJob
{
    public $data;
    abstract public function handle();
    public function handleBackendTask()
    {

        $log = self::class;

        $taskHash = $this->data->taskHash;

        $task = BackendTask::query()->where('status', BackendTask::STATUS_PROCESSING)->whereJsonContains('params', ['taskHash' => $taskHash])->first();

        if (!$task) {
            $log .= 'task not found, data :' . json_encode($this->data);
            \App\Helper::writeLog("kafka_errors", $log);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $log
            ]), 400);
        }

        $task->params = $this->data;
        if (isset($this->data->progress->result) && $this->data->progress->result == 100) {
            $task->status = BackendTask::STATUS_ENDED;
            $task->ended_at = (string) Carbon::now();
            if (isset($this->data->fileUrls)) {
                $task->progress_current = $task->succeed_num = count($this->data->fileUrls);
            }
        } else {
            if (isset($this->data->error)) {
                $task->status = BackendTask::STATUS_ENDED;
            }
        }

        $task->save();

        $log .= 'task handled , data :' . json_encode($this->data);
        \App\Helper::writeLog("kafka_jobs", $log);
    }
}
