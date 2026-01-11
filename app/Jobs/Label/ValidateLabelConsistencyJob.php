<?php

namespace App\Jobs\Label;

use App\Helper;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\ReturnOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ValidateLabelConsistencyJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * 订单
     * @var OutboundOrder|ReturnOrder|OutboundOrderDeliveryBox
     */
    private $order;

    /**
     * ValidateLabelConsistencyJob constructor.
     *
     * @param OutboundOrder|ReturnOrder|OutboundOrderDeliveryBox $order
     * @return void
     */
    public function __construct(OutboundOrder|ReturnOrder|OutboundOrderDeliveryBox $order)
    {
        $this->order = $order;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        try {
            Helper::WriteLog('validate-outbound-orders-label-consistency', "validate label consistency order id: " . $this->order->id . " Type: " . get_class($this->order));
            $this->order->validateLabelConsistency($this->order->getRawOriginal('label_image_url'), false);
        } catch (\Throwable $th) {
            Helper::WriteLog('validate-outbound-orders-label-consistency', "validate label consistency error： " . $th->getMessage());
            throw $th;
        }
    }

    /**
     * 任务失败
     *
     * @param Throwable $exception
     * @return void
     */
    public function failed(Throwable $exception)
    {
        Helper::WriteLog('validate-outbound-orders-label-consistency', 'order id:' . $this->order->id . ' Type:' . get_class($this->order) . " validate label consistency job error：" . $exception->getMessage());
    }
}
