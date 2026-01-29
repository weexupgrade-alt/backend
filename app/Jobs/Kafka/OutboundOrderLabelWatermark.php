<?php

namespace App\Jobs\Kafka;

use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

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
        $orderId = $this->data->orderId;
        $scene = $this->data->scene ?? '';
        $backendTaskId = $this->data->backendTaskId ?? null;
        /** @var \App\OutboundOrder|null $outboundOrder */
        $outboundOrder = null;
        try {
            $logText = "scene: {$scene} , order id: {$orderId} , model id: {$dataId} , job data: ";
            $logText .= json_encode($this->data);
            Helper::writeLog(
                "kafka_outbound_order_watermark_handle",
                $logText . "job data :" . json_encode($this->data)
            );

            $lock = Cache::lock('OutboundOrderLabelWatermarkLock' . $dataId, 20);

            if ($lock->get()) {
                /** @var \App\OutboundOrder|null $outboundOrder */
                $outboundOrder = OutboundOrder::query()->find($dataId);
                if ($outboundOrder == null) {
                    $logText .= "error : order not found , id {$dataId} ";
                    Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                    $lock->release();
                    throw new LogicException(
                        Helper::trans("batch-outbound-orders.batch-print-labels-by-kafka.no-orders-found")
                        . ":" . json_encode($dataId),
                        -3
                    );
                }

                // 用分发时传递的 labelMd5Suffix 来验证，避免事务未提交时查不到最新的值
                $outboundOrder->label_watermark_md5 = $this->data->labelMd5Suffix;
                $outboundOrder->sort_area = $this->data->sort_area;

                //非订单确认场景，无需判断状态
                if ($scene == 'change-channel') {
                    if (!isset($this->data->error)) {
                        DB::transaction(function () use ($outboundOrder) {
                            // 保存 label_change_logs
                            $outboundOrder->labelChangeLogs()->create([
                                'change_type'     => 'watermark',
                                'label_image_url' => $this->data->result->files[0]->oss,
                                'label_md5'       => $outboundOrder->label_watermark_md5,
                            ]);

                            /** @psalm-suppress UndefinedPropertyAssignment */
                            $outboundOrder->label_image_url = $this->data->result->files[0]->oss;
                            $outboundOrder->save();
                        });
                        $logText .= "updated";
                        Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                        $lock->release();
                        return 0;
                    } else {
                        $lock->release();
                        throw new \Exception(
                            Helper::trans("admin-bulk-outbound-order.mark-barcodes.label-watermark-failed-message", [
                                'message' => $this->data->error
                            ])
                        );
                    }
                }

                // 当订单状态异常时，停止继续处理
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                /** @var OutboundOrder $outboundOrder  */
                $orderState = $outboundOrder->state;
                if (
                    !in_array(
                        $orderState,
                        [
                            OutboundOrder::STATE_CONFIRMING,
                            OutboundOrder::STATE_WAITING_FOR_SORT,
                            OutboundOrder::STATE_SORTING,
                            OutboundOrder::STATE_ACCOUNTING_INVENTORY,
                        ]
                    )
                ) {
                    $logText .= "error : order state not confirming , cancel processing, id {$dataId} ";
                    Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                    $lock->release();
                    throw new LogicException(
                        Helper::trans("admin-bulk-outbound-order.mark-barcodes.label-watermark-failed-message-not-confirming", [
                            'ids' => json_encode($dataId)
                        ]),
                        -4
                    );
                }

                //打水印失败
                if (isset($this->data->error)) {
                    $logText .= 'file service error :' . json_encode($this->data->error);
                    $logText .= " , reset order state to draft";
                    //重置订单为草稿状态
                    DB::transaction(function () use ($outboundOrder, &$logText, $backendTaskId) {
                        $outboundOrder->runEvent('cancel_confirm');
                        if ($backendTaskId != null) {
                            $logText .= "，backendTask {$backendTaskId} AsyncDealFailedJobs .";
                            $backendTask = BackendTaskService::makeFromExisted($backendTaskId);
                            /** @psalm-suppress UndefinedMagicPropertyFetch */
                            $backendTask->asyncDealFailedJobs($outboundOrder->id, new LogicException(Helper::trans('admin-bulk-outbound-order.mark-barcodes.label-watermark-failed')));
                        }
                    });
                    Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                    $lock->release();
                    throw new \Exception(Helper::trans("exceptions.common.message", [
                        'message' => $this->data->error
                    ]));
                }
                DB::transaction(function () use ($outboundOrder) {
                    // 保存 label_change_logs
                    $outboundOrder->labelChangeLogs()->create([
                        'change_type'     => 'watermark',
                        'label_image_url' => $this->data->result->files[0]->oss,
                        'label_md5'       => $outboundOrder->label_watermark_md5,
                    ]);

                    /** @psalm-suppress UndefinedPropertyAssignment */
                    $outboundOrder->label_image_url = $this->data->result->files[0]->oss;
                    $outboundOrder->save();
                });
                $logText .= '，handled';
                Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                $lock->release();
            } else {
                $logText .= 'error : can not get lock ';
                Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                throw new LogicException(
                    Helper::trans("admin-bulk-outbound-order.mark-barcodes.label-watermark-failed-message-lock-not-found", [
                        'ids' => json_encode($dataId)
                    ]),
                    -5
                );
            }
        } catch (LogicException $e) {
            $outboundOrder = OutboundOrder::find($dataId);
            // 失败了记录失败信息，记录到订单中
            if ($outboundOrder !== null) {
                $outboundOrder->async_error = $e->getMessage();
                $outboundOrder->save();
            }
            return $e->getCode();
        } catch (\Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            // @codingStandardsIgnoreStart
            $feishuText = "场景: {$scene}, 订单ID: {$orderId}, 异常信息 {$message}，数据: " . json_encode($this->data);
            Feishu::sendNotifyText(
                $feishuText,
                Feishu::LEVEL_ERROR,
                [Feishu::TAG_OUTBOUND_ORDER]
            );
            // @codingStandardsIgnoreEnd
            $logText .= "exception : " . $message . " trace : " . $traceText;
            Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
            if ($outboundOrder !== null) {
                $outboundOrder->async_error =
                    Helper::trans('admin-bulk-outbound-order.mark-barcodes.label-watermark-failed');
                $outboundOrder->save();
            }
            return -6;
        }
        return 0;
    }
}
