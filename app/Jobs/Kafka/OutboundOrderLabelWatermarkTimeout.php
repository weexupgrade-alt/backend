<?php

namespace App\Jobs\Kafka;

use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\Services\Business\BackendTask\BackendTaskService;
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
     * @throws LogicException
     */
    public function handle()
    {
        $dataId = $this->data['ids'];
        /** @var \App\OutboundOrder|null $order */
        $order = null;
        Helper::writeLog(
            "kafka_outbound_order_watermark_timeout",
            "id:{$dataId}, job data :" . json_encode($this->data)
        );

        try {
            $log = 'order id:' . $dataId;
            $lock = Cache::lock('OutboundOrderLabelWatermarkLock' . $dataId, 20);
            if ($lock->get()) {
                /** @var OutboundOrder $order  */
                $order = OutboundOrder::query()->find($dataId);
                if ($order == null) {
                    $log .= ", error : can not find order, id:{$dataId}";
                    Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
                    $lock->release();
                    throw new LogicException(
                        Helper::trans("batch-outbound-orders.batch-print-labels-by-kafka.no-orders-found")
                        . ":" . json_encode($dataId),
                        -1
                    );
                }

                /** @psalm-suppress UndefinedMagicPropertyFetch */
                if ($order->state == OutboundOrder::STATE_DRAFT) { // 订单某种原因已经是草稿状态（例如用户撤回草稿），则无需处理
                    $log .= ", error : order is draft, id:{$dataId}";
                    Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
                    $lock->release();
                    throw new LogicException(
                        Helper::trans("admin-bulk-outbound-order.mark-barcodes.label-watermark-failed-message-draft", [
                                'ids' => $order->orderId,
                            ]),
                        -1
                    );
                }

                if ($order->label_image_url && !$order->isWatermarked()) {
                    /** @psalm-suppress UndefinedMagicPropertyFetch */
                    if ($order->fresh()->state == OutboundOrder::STATE_DRAFT) {
                        throw new LogicException(
                            Helper::trans("admin-bulk-outbound-order.mark-barcodes.label-watermark-failed-message-draft", [
                                'ids' => $order->orderId,
                            ]),
                            -2
                        );
                    }
                    /** @psalm-suppress UndefinedMagicPropertyFetch */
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
                        DB::transaction(function () use ($order) {
                            $order->labelImageWatermarkByKafka();
                        });
                    }
                    if ($rollback) {
                        DB::transaction(function () use ($order) {
                            $order->runEvent('cancel_confirm');
                        });
                    }
                    // @codingStandardsIgnoreStart
                    $retryText = ($retry ? '，重新发送打水印请求' : '，到达重试上限，回滚为草稿') . '，已重试次数' . $retryTimes;
                    $notifyText = "出库单 {$order->orderId} 打水印超时" . $retryText;
                    // @codingStandardsIgnoreEnd
                    Feishu::sendNotifyText($notifyText, Feishu::LEVEL_WARN, [
                        Feishu::TAG_WATERMARK,
                        Feishu::TAG_OUTBOUND_ORDER
                    ]);

                    $log .= $notifyText;
                    Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
                    $lock->release();
                    throw new LogicException(
                        Helper::trans("admin-bulk-outbound-order.mark-barcodes.label-watermark-failed-message-retry-limit", [
                            'ids' => $order->orderId,
                        ]),
                        -2
                    );
                } else {
                    $log .= ", label already watermarked , abort";
                    Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
                    $lock->release();
                }
            } else {
                $log .= 'error : can not get lock ';
                Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
                throw new LogicException(
                    Helper::trans("admin-bulk-outbound-order.mark-barcodes.label-watermark-failed-message-lock-not-found", [
                        'ids' => json_encode($dataId)
                    ]),
                    -5
                );
            }
        } catch (LogicException $e) {// 返回显性提示提示给用户
            // 失败了记录失败信息，记录到订单中
            /** @var OutboundOrder|null $order */
            $order = OutboundOrder::query()->find($dataId);
            if ($order !== null) {
                /** @psalm-suppress UndefinedPropertyAssignment */
                $order->async_error = $e->getMessage();
                $order->save();
            }

            // 尝试获取关联的后台任务ID
            $backendTaskId = $this->data['backendTaskId'] ?? null;
            if ($backendTaskId) {
                try {
                    // 如果存在后台任务，则调用 asyncDealFailedJobs 更新任务状态为失败
                    $backendTask = BackendTaskService::makeFromExisted($backendTaskId);
                    $backendTask->asyncDealFailedJobs($dataId, new LogicException(Helper::trans('admin-bulk-outbound-order.mark-barcodes.label-watermark-failed')));
                } catch (\Throwable $t) {
                    Helper::writeLog("kafka_outbound_order_watermark_timeout", "update backend task failed: " . $t->getMessage());
                }
            }

            return $e->getCode();
        } catch (\Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            // @codingStandardsIgnoreStart
            Feishu::sendNotifyText(
                "出库订单打水印超时检查出错，ID {$dataId}，异常信息 {$message}",
                Feishu::LEVEL_WARN,
                [
                    Feishu::TAG_WATERMARK,
                    Feishu::TAG_OUTBOUND_ORDER
                ]
            );
            // @codingStandardsIgnoreEnd
            $log .= "exception : " . $message . " trace : " . $traceText;
            Helper::writeLog("kafka_outbound_order_watermark_timeout", $log);
            if ($order !== null) {
                /** @psalm-suppress UndefinedPropertyAssignment */
                $order->async_error =
                    Helper::trans('admin-bulk-outbound-order.mark-barcodes.label-watermark-failed-message-already-error');
                $order->save();
            }

            // 尝试获取关联的后台任务ID
            $backendTaskId = $this->data['backendTaskId'] ?? null;
            if ($backendTaskId) {
                try {
                    // 如果存在后台任务，则调用 asyncDealFailedJobs 更新任务状态为失败
                    $backendTask = BackendTaskService::makeFromExisted($backendTaskId);
                    $backendTask->asyncDealFailedJobs($dataId, new LogicException(Helper::trans('admin-bulk-outbound-order.mark-barcodes.label-watermark-failed')));
                } catch (\Throwable $t) {
                    Helper::writeLog("kafka_outbound_order_watermark_timeout", "update backend task failed: " . $t->getMessage());
                }
            }

            return -6;
        }
    }
}
