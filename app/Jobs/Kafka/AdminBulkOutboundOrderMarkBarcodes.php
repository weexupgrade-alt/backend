<?php

namespace App\Jobs\Kafka;

use App\Exceptions\LogicException;
use App\Jobs\Kafka\KafkaJob;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Redis;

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
     */
    public function handle()
    {
        $log = 'job data :' . json_encode($this->data);

        $dataId = $this->data->dataId;
        $orderId = $this->data->orderId;
        $boxCount = $this->data->boxCount;
        //打水印失败
        if (isset($this->data->error)) {
            $log .= 'file service error :' . json_encode($this->data->error);

            //重置订单为草稿状态
            $order = \App\BulkOutboundOrder::find($dataId);
            if ($order->state == \App\BulkOutboundOrder::STATE_CONFIRMING) {
                $order->runEvent('cancel_confirm');
                $log .= "reset order state to draft, order id:{$orderId}";
            }
            \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_handle", $log);
            return -1;
        }

        //已经打水印的数量
        $watermarkedCount = Redis::get('bulk_outbound_order_watermark_counter_' . $orderId);
        $boxId = $this->data->ids;

        /** @var \App\BulkOutboundOrderDeliveryBox $box  */
        $box = \App\BulkOutboundOrderDeliveryBox::find($boxId);

        if ($box == null) {
            $log .= 'box not found ';
            \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_handle", $log);
            return -2;
        }

        $box->label_image_url = $this->data->result->files[0]->oss;
        $box->save();
        $watermarkedCount++;
        if ($watermarkedCount == $boxCount) {
            $log .= 'all box watermarked。';
            Redis::del('bulk_outbound_order_watermark_counter_' . $orderId);
            $order = \App\BulkOutboundOrder::find($dataId);
            if ($order->state == \App\BulkOutboundOrder::STATE_CONFIRMING) {
                $log .= 'order state changed to locked and sorted。';
                $order->runEvent('to_lock_and_sort');
            }
        } else {
            Redis::set('bulk_outbound_order_watermark_counter_' . $orderId, $watermarkedCount);
            $log .= 'watermarked count: ' . $watermarkedCount . ' box count: ' . $boxCount . "。";
        }


        $log .= 'handled';
        \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_handle", $log);
        return 0;
    }
}
