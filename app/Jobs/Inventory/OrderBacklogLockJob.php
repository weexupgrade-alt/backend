<?php

namespace App\Jobs\Inventory;

use App\BulkOutboundOrder;
use App\Helper;
use App\OutboundOrder;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Exceptions\TransferException;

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

    protected array|null $batchUuidAndUsers;

    public function __construct($orderIds, array|null $batchUuidAndUsers = null)
    {
        $this->orderIds = $orderIds;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }

    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }

        foreach ($this->orderIds as $orderId) {
            /** @var OutboundOrder|BulkOutboundOrder $order */
            $order = OutboundOrder::findOrFail($orderId);
            if ($order->isBulkOrder()) {
                $order = BulkOutboundOrder::findOrFail($orderId);
            }
            try {
                Helper::WriteLog('inventory', 'try to lockitem' . $order->id);
                $order->tryLockItems();
            } catch (TransferException $e) {
                Helper::writeLog('item_lock', "relock item in available increase job, order_id: {$order->id}, error message: {$e->getMessage()}, error stack: {$e->getTraceAsString()}");
                Feishu::sendNotifyText("tryLockItems 出现异常，请排查，异常信息：{$e->getMessage()}", Feishu::LEVEL_INFO);
            } catch (\Exception $e) {
                Helper::writeLog('item_lock', "relock item in available increase job, order_id: {$order->id}, error message: {$e->getMessage()}, error stack: {$e->getTraceAsString()}");
                Feishu::sendNotifyText("tryLockItems 出现异常，请排查，异常信息：{$e->getMessage()} ；调用栈：{$e->getTraceAsString()} ", Feishu::LEVEL_ERROR);
            }
        }
    }
}
