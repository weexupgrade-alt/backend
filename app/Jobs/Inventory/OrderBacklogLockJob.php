<?php

namespace App\Jobs\Inventory;

use App\BulkOutboundOrder;
use App\Helper;
use App\OutboundOrder;
use App\Services\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * 小包 和 大宗订单生成下架方案 Job
 */
class OrderBacklogLockJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 5;

    public $timeout = 90;

    public array $orderIds;

    public $type;

    public function __construct($orderIds, $type = OutboundOrder::class)
    {
        $this->orderIds = $orderIds;
        $this->type = $type;
    }

    public function handle(): void
    {
        foreach ($this->orderIds as $orderId) {
            /** @var OutboundOrder $order */
            $order = $this->type == OutboundOrder::class ? OutboundOrder::findOrFail($orderId) : BulkOutboundOrder::findOrFail($orderId);
            try {
                Helper::WriteLog('inventory', 'try to lockitem' . $order->id);
                $order->tryLockItems();
            } catch (\Exception $e) {
                Helper::writeLog('item_lock', "relock item in available increase job, order_id: {$order->id}, error message: {$e->getMessage()}, error stack: {$e->getTraceAsString()}");
                Feishu::sendNotifyText("tryLockItems 出现异常，请排查，异常信息：{$e->getMessage()} ；调用栈：{$e->getTraceAsString()} ", Feishu::LEVEL_ERROR);
            }
        }
    }
}
