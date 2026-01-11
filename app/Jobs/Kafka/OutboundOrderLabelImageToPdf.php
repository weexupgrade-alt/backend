<?php

namespace App\Jobs\Kafka;

use App\Exceptions\LogicException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Helper;

/**
 * Kafka异步任务-小包图片转PDF
 */

class OutboundOrderLabelImageToPdf extends KafkaJob implements ShouldQueue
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
        $log = 'OutboundOrderLabelImageToPdf , ';

        $orderId = $this->data->ids;

        /** @var \App\OutboundOrder $order  */
        $order = \App\OutboundOrder::find($orderId);

        if ($order == null) {
            $log .= 'order not found ,';
            $log .= 'data :' . json_encode($this->data);
            \App\Helper::writeLog("kafka_errors", $log);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $log
            ]), 400);
        }

        // 用分发时传递的 labelMd5Suffix 来验证，避免事务未提交时查不到最新的值
        $order->label_md5 = $this->data->labelMd5Suffix;

        // 保存 label_change_logs
        $order->labelChangeLogs()->create([
            'change_type' => 'getlabel',
            'label_md5' => $order->label_md5,
            'label_image_url' => $this->data->result->files[0]->oss,
        ]);

        $order->label_image_url = $this->data->result->files[0]->oss;
        $order->save();

        $log .= 'handled ,';
        $log .= 'data :' . json_encode($this->data);
        \App\Helper::writeLog("kafka_errors", $log);
    }
}
