<?php

namespace App\Jobs\Kafka;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * @deprecated 此函数废弃，大宗小包打水印合并在一起，保留一段时间 删除此文件
 * Kafka异步任务-大宗出库批量打水印
 */
class AdminBulkOutboundOrderMarkBarcodesDeprecated extends KafkaJob implements ShouldQueue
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
        $dataId = $this->data->dataId;
        $orderId = $this->data->orderId;
        $backendTaskId = isset($this->data->backendTaskId) ? $this->data->backendTaskId : null;

        try {
            \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_handle", "id {$dataId} , order id : {$orderId}, job data :" . json_encode($this->data));
            $log = "id {$dataId} , order id : {$orderId} , ";
            // 获取20秒的锁
            $lock = Cache::lock('AdminBulkOutboundOrderMarkBarcodesLock' . $orderId, 20);
            if ($lock->get()) {
                $order = \App\BulkOutboundOrder::find($dataId);

                if ($order == null) {
                    $log .= "error : order not found ";
                    \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_handle", $log);
                    $lock->release();
                    return -3;
                }

                // 当订单状态异常时，停止继续处理
                if (
                    !in_array($order->state, [
                        BulkOutboundOrder::STATE_WAITING_FOR_SORT,
                        BulkOutboundOrder::STATE_SORTING,
                        BulkOutboundOrder::STATE_CONFIRMING,
                        BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY,
                    ])
                ) {
                    $log .= "error : order state not confirming , abort " . $order->state;
                    \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_handle", $log);
                    $lock->release();
                    return -4;
                }


                //打水印失败
                if (isset($this->data->error)) {
                    $log .= 'file service error :' . json_encode($this->data->error);
                    $log .= ', cancel confirm';
                    DB::transaction(function () use ($order, &$log, $backendTaskId) {
                        $order->runEvent('cancel_confirm');
                        if ($backendTaskId != null) {
                            $log .= "，backendTask {$backendTaskId} AsyncDealFailedJobs .";
                            $backendTask = BackendTaskService::makeFromExisted($backendTaskId);
                            $backendTask->asyncDealFailedJobs($order->id, new LogicException(Helper::trans('admin-bulk-outbound-order.mark-barcodes.label-watermark-failed')));
                        }
                    });
                    \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_handle", $log);
                    $lock->release();
                    return -1;
                }

                $order = \App\BulkOutboundOrder::find($dataId);
                // 标记一下订单已经打好水印
                $order->label_image_url = $this->data->result->files[0]->oss;
                $order->save();
                $log .= 'handled';
                \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_handle", $log);
                $lock->release();
                return 0;
            } else {
                $log .= 'error : can not get lock ';
                \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_handle", $log);
                return -5;
            }
        } catch (\Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            \App\Services\Internal\Notify\Feishu::sendNotifyText(
                "大宗订单打水印出错，订单ID {$orderId}，异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                Feishu::LEVEL_ERROR,
                [
                    Feishu::TAG_BULK_OUTBOUND_ORDER,
                ]
            );
            $log .= "exception : " . $message . " trace : " . $traceText;
            \App\Helper::writeLog("kafka_bulk_outbound_order_watermark_handle", $log);
            return -6;
        }
    }
}
