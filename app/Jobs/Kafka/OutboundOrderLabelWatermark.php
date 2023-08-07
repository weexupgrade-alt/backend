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
 * Kafka异步任务-小包图片打水印
 */

class OutboundOrderLabelWatermark extends KafkaJob implements ShouldQueue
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
        $logText = 'OutboundOrderLabelWatermark , ';

        /** @var \App\OutboundOrder $outboundOrder  */
        $outboundOrder = \App\OutboundOrder::find($this->data->ids);

        if ($outboundOrder == null) {
            $logText .= 'order not found ,';
            $logText .= 'data :' . json_encode($this->data);
            \App\Helper::writeLog("kafka_errors", $logText);
            throw new LogicException($logText, 400);
        }

        $outboundOrder->label_image_url = $this->data->result->files[0]->oss;
        $outboundOrder->save();

        $logText .= 'handled ,';
        $logText .= 'data :' . json_encode($this->data);
        \App\Helper::writeLog("kafka_errors", $logText);
    }
}
