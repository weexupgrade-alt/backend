<?php

namespace App\Jobs\Kafka;

use App\Jobs\Kafka\KafkaJob;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\BackendTask;
use App\BatchOutboundOrder;
use Carbon\Carbon;
use App\Exceptions\LogicException;

/**
 * Kafka异步任务-出库批量打印标签
 */

class AdminBatchOutboundOrderBulkPrintLabels extends KafkaJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $data;

    /**
     * Create a new job instance.
     *
     * @param $taskId
     */
    public function __construct($data)
    {
        $this->data = $data;
        $this->onConnection('kafka')->onQueue('file-service');
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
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

        $id = $this->data->ids;
        $batchOrder = BatchOutboundOrder::find($id);
        if (isset($this->data->progress->result) && $this->data->progress->result == 100) {
            $task->status = BackendTask::STATUS_ENDED;
            $task->ended_at = (string) Carbon::now();
            if (isset($this->data->fileUrls)) {
                $task->progress_current = $task->succeed_num = count($this->data->fileUrls);
            }
            // todo: 如果合成完成，标记为成功，并记录 label_url
//            $batchOrder->bulkPrintSuccess($this->data->fileUrls);
        } else {
            if (isset($this->data->error)) {
                $batchOrder->bulkPrintError($this->data->error);

                \App\Helper::writeLog("kafka_bulk_print_labels_error", $this->data->error);

                $task->status = BackendTask::STATUS_ENDED;
            }
        }

        $task->save();

        $log .= 'task handled , data :' . json_encode($this->data);
        \App\Helper::writeLog("kafka_jobs", $log);
    }
}
