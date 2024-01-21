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
 * Kafka异步任务-大宗出库单打水印
 * 延迟任务
 * 检查超时未确认的订单还原为草稿状态
 */

class AdminBulkOutboundOrderMarkBarcodesTimeout implements ShouldQueue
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
        $this->delay(Carbon::now()->addSeconds(5 * 60));
    }

    /**
     * Execute the job.
     *
     */
    public function handle()
    {
        $dataId = $this->data['dataId'];
        $orderId = $this->data['orderId'];
        try {
            \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_timeout", "order id:{$orderId}, job data :" . json_encode($this->data));
            $log = " order id : {$orderId}";
            // 获取20秒的锁
            $lock = Cache::lock('AdminBulkOutboundOrderMarkBarcodesLock' . $orderId, 20);
            if ($lock->get()) {
                $order = \App\BulkOutboundOrder::find($dataId);

                if ($order == null) {
                    $log .= ", error order not exists or deleted";
                    \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_timeout", $log);
                    return -1;
                }


                if ($order->fresh()->state == \App\BulkOutboundOrder::STATE_CONFIRMING) {
                    Feishu::sendNotifyText("大宗订单打水印超时，回滚为草稿，订单号：{$orderId}", Feishu::LEVEL_ERROR, [
                        Feishu::TAG_BULK_OUTBOUND_ORDER,
                    ]);
                    \DB::transaction(function () use ($order) {
                        $order->runEvent('cancel_confirm');
                    });
                    $log .= ", order confirm timeout , reset order state to draft2";
                    \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_timeout", $log);
                    return -2;
                }
                $lock->release();
            } else {
                $log .= ", error get lock ";
                \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_timeout", $log);
                return -3;
            }

            $log .= ", order state not confirming";
            \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_timeout", $log);
        } catch (\Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Feishu::sendNotifyText("大宗订单打水印超时检查出错，订单ID {$orderId}，异常信息 {$message}，trace：" . str_limit($traceText, 1000), Feishu::LEVEL_WARN, [
                Feishu::TAG_WATERMARK,
                Feishu::TAG_TIMEOUT,
                Feishu::TAG_BULK_OUTBOUND_ORDER
            ]);
            $log .= ", exception : " . $message . " trace : " . $traceText;
            \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_timeout", $log);
            return -4;
        }

        return 0;
    }
}
