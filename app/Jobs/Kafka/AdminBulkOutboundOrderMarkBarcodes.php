<?php

namespace App\Jobs\Kafka;

use App\Exceptions\LogicException;
use App\Jobs\Kafka\KafkaJob;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Kafka异步任务-大宗出库批量打水印
 */

class AdminBulkOutboundOrderMarkBarcodes extends KafkaJob implements ShouldQueue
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
        $log = 'AdminBulkOutboundOrderMarkBarcodes , ';

        $boxId = $this->data->ids;

        /** @var \App\BulkOutboundOrderDeliveryBox $box  */
        $box = \App\BulkOutboundOrderDeliveryBox::find($boxId);

        if ($box == null) {
            $log .= 'box not found ,';
            $log .= 'data :' . json_encode($this->data);
            \App\Helper::writeLog("kafka_errors", $log);
            throw new LogicException($log, 400);
        }

        $box->label_image_url = $this->data->result->files[0]->oss;
        $box->save();

        $log .= 'handled ,';
        $log .= 'data :' . json_encode($this->data);
        \App\Helper::writeLog("kafka_errors", $log);
    }
}
