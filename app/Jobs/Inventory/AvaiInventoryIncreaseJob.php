<?php

namespace App\Jobs\Inventory;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Helper;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use App\SortableOrder;
use App\Warehouse;
use Illuminate\Database\QueryException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

class AvaiInventoryIncreaseJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    protected $warehouseId;

    protected $commodityId;

    protected $type;


    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 5;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 90;

    /**
     * The number of seconds to wait before retrying the job.
     *
     * @var int
     */
    public $backoff = 120;

    /**
     * The number of seconds after which the job's unique lock will be released.
     *
     * @var int
     */
    public $uniqueFor = 600;

    /**
     * The unique ID of the job.
     * 可以去除重复的job
     *
     * @return string
     */
    public function uniqueId()
    {
        return 'InventoryIncreaseJob|' . $this->warehouseId . '|' . $this->commodityId;
    }

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($warehouseId, $commodityId, $type)
    {
        $this->warehouseId = $warehouseId;
        $this->commodityId = $commodityId;
        $this->type = $type;
    }


    /**
     * Execute the job.
     * @return void
     */
    public function handle()
    {
        Helper::WriteLog('inventory', __CLASS__ . ' Start: ' . $this->warehouseId . '|' . $this->commodityId . '|' . $this->type);

        if ($this->type == OutboundOrder::class) {
            $commodity = Commodity::find($this->commodityId);
            if (!$commodity) {
                return;
            }
            $totalCount = $commodity->totalCountByWarehouse($this->warehouseId);   // 获取总数
            $sortingCount = $commodity->sortingCountByWarehouse($this->warehouseId); // 获取锁定数
        } else {
            $commodity = BulkCommodity::find($this->commodityId);
            if (!$commodity) {
                return;
            }
            $totalCount = $commodity->warehouseNotTransportMountedCountRealTime($this->warehouseId);   // 获取总数
            $sortingCount = $commodity->sortingCountByWarehouse($this->warehouseId);   // 获取总数
        }
        Helper::WriteLog('inventory', __CLASS__ . ' totalCount: ' . $totalCount . ', sortingCount: ' . $sortingCount);

        if (($availableCount = $totalCount - $sortingCount) > 0) { //如果大于0
            // 从订单表中，选出有可能能够变为有货的
            // 排补货优先级怎么排？应该只能按确认先后来排了，因为一个订单可能有多个商品，所以想在一次排列中知道是否能变有货，是不可能的

            // 找到缺货的订单
            $query = $this->type == OutboundOrder::class ? OutboundOrder::query() : BulkOutboundOrder::query();
            $orderQuery = $query
                ->where('user_id', $commodity->user_id)
                ->where('state', SortableOrder::STATE_WAITING_FOR_SORT)
                ->where('stock_sufficiency', false)
                ->whereHas('items', function ($query) use ($commodity, $availableCount) {
                    $query->where('commodity_id', $commodity->id)
                        ->where('count', '<=', $availableCount);
                })->orderBy('confirm_at', 'asc');

            $errorCount = 0;
            foreach ($orderQuery->get() as $order) {
                Helper::WriteLog('inventory', 'try to relock' . $order->id);
                try {
                    $lockedResult = $order->tryLockStockSufficiency(); //尝试锁订单
                    if (true === $order->isStockSufficiency()) {
                        Helper::WriteLog('inventory', __CLASS__ . ' LOCKED ONE: ' . $order->id);
                        $availableCount = $lockedResult[$commodity->id]['leftAvailableCount'];
                        if ($availableCount < 1) {
                            break;
                        }
                    }
                } catch (\Exception $e) {
                    Helper::WriteLog('inventory', __CLASS__ . ' ERROR: ' . Helper::exceptionSimpleMsg($e));
                    $errorCount++;
                    //如果是DB上锁或Cache上锁失败，或提示性错误，就跳过；否则就发飞书通知
                    if (!$e instanceof QueryException && !$e instanceof LogicException && !$e instanceof InventoryException) {
                        NotifyServer::sendError($e, [Feishu::TAG_STORAGE], Feishu::LEVEL_ERROR);
                    }
                    if ($e instanceof QueryException) {
                        sleep(2);
                    }
                }
            }

            if ($errorCount > 0 && $availableCount > 0) {
                // 有错且有货，就继续试下一次，反正下一次是重新查询出只符合条件的订单
                // 要注意不能死循环。用$tries控制
                $msg = 'try again with errorCount=' . $errorCount . ', availableCount=' . $availableCount;
                Helper::WriteLog('inventory', __CLASS__ . ' AGAIN: ' . $msg);
                throw new LogicException($msg);
            }
        }

        // 储位3.0： 如果是小包订单，且为流通区发货，则尝试为该商品所在订单，按顺序依次锁定流通区库存 --废弃了
        if ($this->type == OutboundOrder::class) {
            /** @var Commodity $commodity */
            $commodity = Commodity::findOrFail($this->commodityId);
            Helper::writeLog('item_lock', "relock item in available increase job, commodity_id: {$commodity->id}, warehouse_id: {$this->warehouseId}");
            $orders = OutboundOrder::where('user_id', $commodity->user_id)
                ->where('state', SortableOrder::STATE_WAITING_FOR_SORT)
                ->where('stock_sufficiency', true) // 必须要订单所有 sku 都库存充足。如果是增加库存的操作，如上架/撤回订单，该脚本的前面的逻辑会将订单置为库存充足
                ->whereHas('items', function ($query) use ($commodity) {
                    $query->where('commodity_id', $commodity->id)
                        ->where(function ($query) {
                            $query->whereNull('lock_status')
                                ->orWhere('lock_status', '!=', OrderItem::SKU_SUFFINCIENCY);
                        });
                })->orderBy('confirm_at', 'asc')->get();
            foreach ($orders as $order) {
                try {
                    $order->tryLockItems();
                } catch (\Exception $e) {
                    Helper::writeLog('item_lock', "relock item in available increase job, order_id: {$order->id}, error message: {$e->getMessage()}, error stack: {$e->getTraceAsString()}");
                    Feishu::sendNotifyText("tryLockItems 出现异常，请排查，异常信息：{$e->getMessage()} ；调用栈：{$e->getTraceAsString()} ", Feishu::LEVEL_ERROR);
                }
            }
        }
    }
}
