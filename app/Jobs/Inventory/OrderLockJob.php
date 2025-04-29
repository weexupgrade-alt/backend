<?php

namespace App\Jobs\Inventory;

use App\BulkOutboundOrder;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Exceptions\TransferException;
use App\Helper;
use App\OutboundOrder;
use App\Services\Business\Notify\NotifyServer;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * 订单锁库存 (stock_sufficiency) Job
 */
class OrderLockJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 5;

    public $timeout = 90;
    public array $orderIds;
    private mixed $commodity;

    private $errorCount = 0;
    public $orderResults = [];

    protected array|null $batchUuidAndUsers;

    public function __construct($orderIds, $commodity, array|null $batchUuidAndUsers = null)
    {
        $this->orderIds = $orderIds;
        $this->commodity = $commodity;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
        Helper::writeLog('inventory', 'OrderLockJob construct: ' . json_encode($this->orderIds) . ' ' . $this->commodity->id);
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

            Helper::WriteLog('inventory', 'try to relock' . $order->id . ' ' . $order->orderId);
            try {
                $lockedResult = $order->tryLockStockSufficiency(); //尝试锁订单

                $this->orderResults[$order->id]['result'] = $lockedResult === false ? 'skipped' : $lockedResult;
                $this->orderResults[$order->id]['err_msg'] = '';

                if ($lockedResult !== false && true === $order->isStockSufficiency()) {
                    Helper::WriteLog('inventory', __CLASS__ . ' LOCKED ONE: ' . $order->id . ' ' . $order->orderId);
                    $availableCount = $lockedResult[$this->commodity->id]['leftAvailableCount'];

                    // 订单层面库存充足，则开始生成下架方案
                    try {
                        $order->tryLockItems();
                    } catch (TransferException $e) {
                        Helper::writeLog('item_lock', "relock item in available increase job, order_id: {$order->id}, {$order->orderId}, error message: {$e->getMessage()}, error stack: {$e->getTraceAsString()}");
                        Feishu::sendNotifyText("tryLockItems 出现异常，请排查，异常信息：{$e->getMessage()}", Feishu::LEVEL_INFO);
                    } catch (\Exception $e) {
                        Helper::writeLog('item_lock', "relock item in available increase job, order_id: {$order->id}, {$order->orderId}, error message: {$e->getMessage()}, error stack: {$e->getTraceAsString()}");
                        Feishu::sendNotifyText("tryLockItems 出现异常，请排查，异常信息：{$e->getMessage()} ；调用栈：{$e->getTraceAsString()} ", Feishu::LEVEL_ERROR);
                    }
                    if ($availableCount < 1) {
                        break;
                    }
                }
            } catch (\Exception $e) {
                $this->orderResults[$order->id]['result'] = 'exception';
                $this->orderResults[$order->id]['err_msg'] = $e->getMessage();

                Helper::WriteLog('inventory', __CLASS__ . "{$order->orderId} ERROR: " . Helper::exceptionSimpleMsg($e));
                $this->errorCount++;
                //如果是DB上锁或Cache上锁失败，或提示性错误，就跳过；否则就发飞书通知
                if (!$e instanceof QueryException && !$e instanceof LogicException && !$e instanceof InventoryException) {
                    NotifyServer::sendError($e, [Feishu::TAG_STORAGE], Feishu::LEVEL_ERROR);
                }
                if ($e instanceof QueryException) {
                    sleep(2);
                }
            }
        }

        Helper::writeLog('inventory', $this->orderResults);

        if ($this->errorCount > 0) {
            // 有错且有货，就继续试下一次，反正下一次是重新查询出只符合条件的订单
            // 要注意不能死循环。用$tries控制
            $msg = 'try again with errorCount=' . $this->errorCount;
            Helper::WriteLog('inventory', __CLASS__ . ' AGAIN: ' . $msg);
            throw new LogicException(
                Helper::trans("exceptions.common.message", [
                    'message' => $msg
                ])
            );
        }
    }
}
