<?php

namespace App\Jobs\Kafka;

use App\OutboundOrder;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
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
        $this->data = $data;
        $this->delay(Carbon::now()->addSeconds($this->delaySeconds));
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

                if ($order->state == OutboundOrder::STATE_DRAFT) { // 订单某种原因已经是草稿状态（例如用户撤回草稿），则无需处理
                    $log .= ", error : order is draft, id:{$dataId}";
                    \App\Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
                    $lock->release();
                    return -1;
                }

                if (!$order->isWatermarked()) {
                    $retryKey = 'outbound_order_watermark_timeout_retry_times_' . $order->orderId;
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
                        // 达到重试上限，回滚为草稿
                        $rollback = true;
                    }

                    if ($retry) {
                        \DB::transaction(function () use ($order) {
                            $order->labelImageWatermarkByKafka();
                        });
                    }
                    if ($rollback) {
                        \DB::transaction(function () use ($order) {
                            $order->runEvent('cancel_confirm');
                        });
                    }

                    $retryText = ($retry ? '，重新发送打水印请求' : '，到达重试上限，回滚为草稿') . '，已重试次数' . $retryTimes;
                    $notifyText = "小包出库单 {$order->orderId} 打水印超时" . $retryText;
                    \App\Services\Internal\Notify\Feishu::sendNotifyText($notifyText, Feishu::LEVEL_WARN, [
                        Feishu::TAG_WATERMARK,
                        Feishu::TAG_OUTBOUND_ORDER
                    ]);

                    $log .= $notifyText;
                    \App\Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
                    $lock->release();
                    return -2;
                } else {
                    $log .= ", label already watermarked , abort";
                    \App\Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
                    $lock->release();
                    return -3;
                }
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
            \App\Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
            return -6;
        }
    }
}
