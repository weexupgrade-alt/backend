<?php

namespace App\Jobs\Kafka;

use App\BackendTask;
use App\Helper;
use App\OutboundOrderPickingBatch;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * @deprecated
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
        Helper::deprecatedLog("AdminBatchOutboundOrderBulkPrintLabels");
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

        $log = 'job data :' . json_encode($this->data);

        $taskHash = $this->data->taskHash;

        $task = BackendTask::query()->whereJsonContains('params', ['taskHash' => $taskHash])->first();

        if (!$task) {
            $log .= ' task not found';
            \App\Helper::writeLog("kafka_bulk_outbound_order_create_batch", $log);
            return;
        }

        $task->params = $this->data;

        $id = $this->data->ids;
        $batchOrder = OutboundOrderPickingBatch::find($id);
        if (isset($this->data->progress->result) && $this->data->progress->result == 100) {
            $task->status = BackendTask::STATUS_ENDED;
            $log .= ' task finished，';
            $task->ended_at = (string) Carbon::now();
            if (isset($this->data->fileUrls)) {
                $task->progress_current = $task->succeed_num = count($this->data->fileUrls);
            }
            if (!$batchOrder) {
                $log .= ' batch order' . $id . ' print success but deleted';
            } else {
                $batchOrder->bulkPrintSuccess($this->data->result->pdf->oss);
                $log .= ' save label image to batch order';
            }
        } else {
            if (isset($this->data->error)) {
                $log .= 'task  error :' . json_encode($this->data->error);
                if (!$batchOrder) {
                    $log .= ' batch order' . $id . ' print error but deleted';
                } else {
                    $batchOrder->bulkPrintError($this->data->error);
                }
                $task->status = BackendTask::STATUS_ENDED;
            }
        }

        $task->save();

        $log .= 'handled ';
        \App\Helper::writeLog("kafka_bulk_outbound_order_create_batch", $log);
    }
}
