<?php

namespace App\Jobs\Kafka;

use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Helper;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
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
        $orderId = $this->data->orderId;
        $scene = $this->data->scene ?? '';
        try {
            $logText = "scene: {$scene} , order id: {$orderId} , model id: {$dataId} , ";
            \App\Helper::writeLog("kafka_outbound_order_watermark_handle", $logText . "job data :" . json_encode($this->data));

            $lock = Cache::lock('OutboundOrderLabelWatermarkLock' . $dataId, 20);

            if ($lock->get()) {
                /** @var OutboundOrder $outboundOrder  */
                $outboundOrder = OutboundOrder::find($dataId);
                if ($outboundOrder == null) {
                    $logText .= "error : order not found , id {$dataId} ";
                    \App\Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                    $lock->release();
                    return -3;
                }

                //非订单确认场景，无需判断状态
                if ($scene != 'confirm') {
                    if (!isset($this->data->error)) {
                        \DB::transaction(function () use ($outboundOrder) {
                            $outboundOrder->label_image_url = $this->data->result->files[0]->oss;
                            $outboundOrder->save();
                        });
                        $logText .= "updated";
                        \App\Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                        $lock->release();
                        return 0;
                    } else {
                        $lock->release();
                        throw new LogicException(Helper::trans("exceptions.common.message", [
                            'message' => $this->data->error
                        ]));
                    }
                }

                // 当订单状态异常时，停止继续处理
                if (!in_array($outboundOrder->state, [OutboundOrder::STATE_CONFIRMING, OutboundOrder::STATE_WAITING_FOR_SORT])) {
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
                        $outboundOrder->runEvent('cancel_confirm');
                    });
                    $logText .= " , reset order state to draft";
                    \App\Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
                    $lock->release();
                    throw new LogicException(Helper::trans("exceptions.common.message", [
                        'message' => $this->data->error
                    ]));
                }
                \DB::transaction(function () use ($outboundOrder) {
                    $outboundOrder->label_image_url = $this->data->result->files[0]->oss;
                    $outboundOrder->save();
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
            \App\Services\Internal\Notify\Feishu::sendNotifyText(
                "小包订单打水印出错，场景: {$scene} , 订单ID: {$orderId}, 异常信息 {$message}，数据: " . json_encode($this->data) . "，trace：" . str_limit($traceText, 1000),
                Feishu::LEVEL_ERROR,
                [Feishu::TAG_OUTBOUND_ORDER]
            );
            $logText .= "exception : " . $message . " trace : " . $traceText;
            \App\Helper::writeLog("kafka_outbound_order_watermark_handle", $logText);
            return -6;
        }

        return 0;
    }
}
