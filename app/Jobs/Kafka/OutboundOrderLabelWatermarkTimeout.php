<?php

namespace App\Jobs\Kafka;

use App\Services\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;

/**
 * Kafka异步任务-小包出库打水印
 * 延迟任务
 * 检查超时未确认的订单还原为草稿状态
 */

class OutboundOrderLabelWatermarkTimeout implements ShouldQueue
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
        $this->delay(Carbon::now()->addSeconds(60 * 5));
    }

    /**
     * Execute the job.
     *
     */
    public function handle()
    {

        $dataId = $this->data['ids'];

        \App\Helper::writeLog("kafka_outbound_order_watermark_timeout", "id:{$dataId}, job data :" . json_encode($this->data));

        try {
            $log = 'order :' . $dataId;
            $lock = Cache::lock('OutboundOrderLabelWatermarkLock' . $dataId, 20);
            if ($lock->get()) {
                /** @var \App\OutboundOrder $order  */
                $order = \App\OutboundOrder::find($dataId);

                if ($order == null) {
                    $log .= ", error : can not find order, id:{$dataId}";
                    \App\Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
                    $lock->release();
                    return -1;
                }

                // 如果 label_image_url 和最初的地址一样，则认为没有打水印成功
                if (
                    is_array($order->meta) && isset($order->meta['origin_label'])
                    && $order->getAttributes()['label_image_url'] == $order->meta['origin_label']
                ) {
                    Feishu::sendNotifyText("小包出库单打水印超时，回滚为草稿，订单号：{$order->orderId}", Feishu::LEVEL_WARN, [
                        Feishu::TAG_WATERMARK,
                        Feishu::TAG_OUTBOUND_ORDER
                    ]);
                    \DB::transaction(function () use ($order) {
                        $order->runEvent('cancel_confirm');
                    });
                    $log .= ", error : order confirm timeout , reset order state to draft";
                    \App\Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
                    $lock->release();
                    return -2;
                }

                $log .= ", order state not confirming";
                \App\Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
                $lock->release();
            } else {
                $log .= 'error : can not get lock ';
                \App\Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
                return -5;
            }
        } catch (\Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Feishu::sendNotifyText(
                "小包订单打水印超时检查出错，ID {$dataId}，异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                Feishu::LEVEL_WARN,
                [
                    Feishu::TAG_WATERMARK,
                    Feishu::TAG_OUTBOUND_ORDER
                ]
            );
            $log .= "exception : " . $message . " trace : " . $traceText;
            \App\Helper::writeLog("kafka_outbound_order_watermark_handle", $log);
            return -6;
        }
        return 0;
    }
}
