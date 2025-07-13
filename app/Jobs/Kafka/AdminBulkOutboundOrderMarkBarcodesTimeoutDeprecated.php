<?php

namespace App\Jobs\Kafka;

use App\Helper;
use App\OutboundOrder;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * @deprecated 此函数废弃，大宗小包打水印合并在一起，保留一段时间 删除此文件
 * Kafka异步任务-大宗出库单打水印
 * 延迟任务
 * 检查超时未确认的订单还原为草稿状态
 */
// @codingStandardsIgnoreStart
class AdminBulkOutboundOrderMarkBarcodesTimeoutDeprecated implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $data;

    private $retyrTimesLimit = 5;
    private $delaySeconds = 5 * 60;
    private $retryBufferTime = 60;

    /**
     * Create a new job instance.
     *
     * @param $taskId
     */
    public function __construct($data)
    {
        Helper::deprecatedLog("AdminBulkOutboundOrderMarkBarcodesTimeoutDeprecated");
        $this->data = $data;
        $this->delay(Carbon::now()->addSeconds($this->delaySeconds));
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
                    $lock->release();
                    return -1;
                }

                if ($order->state == OutboundOrder::STATE_DRAFT) { // 订单某种原因已经是草稿状态（例如用户撤回草稿），则无需处理
                    $log .= ", error : order is draft, id:{$dataId}";
                    \App\Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
                    $lock->release();
                    return -1;
                }

                if (!$order->isWatermarked()) {
                    if ($order->fresh()->state == \App\BulkOutboundOrder::STATE_DRAFT) {
                        return -2;
                    }

                    $retryKey = 'bulk_order_watermark_timeout_retry_times_' . $orderId;
                    $retry = false;
                    $rollback  = false;

                    $retryTimes = cache::get($retryKey, 0);
                    if ($retryTimes < $this->retyrTimesLimit) {
                        // 累计重试次数，设置过期时间为下一次超时检查后 60 秒
                        $expireTime =  now()->addSeconds($this->delaySeconds + $this->retryBufferTime);
                        Cache::put(
                            $retryKey,
                            ++$retryTimes,
                            $expireTime
                        );
                        $retry = true;
                    } else {
                        $rollback = true;
                    }

                    if ($retry) {
                        DB::transaction(function () use ($order) {
                            $order->markBarcodesToPDFByKafka();
                        });
                    }
                    if ($rollback) {
                        DB::transaction(function () use ($order, &$log) {
                            $order->runEvent('cancel_confirm');
                        });
                    }

                    $retryText = ($retry ? '，重新发送打水印请求' : '，到达重试上限，回滚为草稿') . '，已重试次数' . $retryTimes;
                    $notifyText = "大宗订单 {$orderId} 打水印超时" . $retryText;
                    \App\Services\Internal\Notify\Feishu::sendNotifyText($notifyText, Feishu::LEVEL_WARN, [
                        Feishu::TAG_BULK_OUTBOUND_ORDER,
                    ]);
                    $log .= $notifyText;
                    \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_timeout", $log);
                    $lock->release();
                    return -2;
                } else {
                    $log .= ", order state not confirming";
                    \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_timeout", $log);
                    $lock->release();
                }
            } else {
                $log .= ", error get lock ";
                \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_timeout", $log);
                return -3;
            }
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
// @codingStandardsIgnoreEnd