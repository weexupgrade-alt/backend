<?php

namespace App\Jobs\Kafka;

use App\Exceptions\LogicException;
use App\Jobs\Kafka\KafkaJob;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;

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
     * @return int
     */
    public function handle()
    {
        $dataId = $this->data->ids;

        try {
            \App\Helper::writeLog("kafka_outbound_order_watermark_handle", "id:{$dataId}, job data :" . json_encode($this->data));

            $logText = 'data id : ' . $dataId;

            $lock = Cache::lock('OutboundOrderLabelWatermarkLock' . $dataId, 20);

            if ($lock->get()) {
                /** @var \App\OutboundOrder $outboundOrder  */
                $outboundOrder = \App\OutboundOrder::find($dataId);
                if ($outboundOrder == null) {
                    $logText .= "error : order not found , id {$dataId} ";
                    \App\Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                    $lock->release();
                    return -3;
                }

                // 当订单状态异常时，停止继续处理
                if ($outboundOrder->state != \App\OutboundOrder::STATE_CONFIRMING) {
                    $logText .= "error : order state not confirming , cancel processing, id {$dataId} ";
                    \App\Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                    $lock->release();
                    return -4;
                }

                //打水印失败
                if (isset($this->data->error)) {
                    $logText .= 'file service error :' . json_encode($this->data->error);

                    //重置订单为草稿状态
                    \DB::transaction(function () use ($outboundOrder) {
                        $outboundOrder->runEvent('cancel_confirming');
                    });
                    $logText .= "reset order state to draft, order id:{$dataId}";

                    \App\Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                    $lock->release();
                    return -1;
                }
                \DB::transaction(function () use ($outboundOrder) {
                    $outboundOrder->label_image_url = $this->data->result->files[0]->oss;
                    $outboundOrder->save();
                    $outboundOrder->runEvent('confirming');
                });
                $logText .= '，handled';
                \App\Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                $lock->release();
            } else {
                $logText .= 'error : can not get lock ';
                \App\Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                return -5;
            }
        } catch (\Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            \App\Services\Notify\Feishu::sendNotifyText(
                "小包订单打水印出错，ID {$dataId}，异常信息 {$message}，trace：" . str_limit($traceText, 1000)
            );
            $logText .= "exception : " . $message . " trace : " . $traceText;
            \App\Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
            return -6;
        }

        return 0;
    }
}
