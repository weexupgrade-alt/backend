<?php

namespace App\Jobs\Inventory;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Helper;
use App\LockableOrder;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\BusinessEvents\BusinessEventsInventory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class AvaiInventoryIncreaseJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    protected $warehouseId;

    protected $commodityId;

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

    protected array|null $batchUuidAndUsers;

    /**
     * The unique ID of the job.
     * 可以去除重复的job
     *
     * @return string
     */
    public function uniqueId()
    {
        $uniqueId = 'InventoryIncreaseJob|' . $this->warehouseId . '|' . $this->commodityId;
        if (app()->environment('testing')) { // 测试环境不去重，使得能更好断言
            $uniqueId .= '|' . uniqid();
        }
        return $uniqueId;
    }

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($warehouseId, $commodityId, array|null $batchUuidAndUsers = null)
    {
        $this->warehouseId = $warehouseId;
        $this->commodityId = $commodityId;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }


    /**
     * Execute the job.
     * @return void
     */
    public function handle()
    {
        Helper::WriteLog('inventory', __CLASS__ . ' Start: ' . $this->warehouseId . '|' . $this->commodityId);

        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }

        $commodity = Commodity::find($this->commodityId);
        if (!$commodity) {
            return;
        }
        $totalCount = $commodity->warehouseNotTransportMountedCountRealTime($this->warehouseId);   // 获取总数
        $sortingCount = $commodity->sortingCountByWarehouse($this->warehouseId);   // 获取锁定数

        Helper::WriteLog('inventory', __CLASS__ . ' totalCount: ' . $totalCount . ', sortingCount: ' . $sortingCount);

        $queue = BusinessEventsInventory::getQueue($commodity->user_id);

        if (($availableCount = $totalCount - $sortingCount) > 0) { //如果大于0
            // 从订单表中，选出有可能能够变为有货的
            // 排补货优先级怎么排？应该只能按确认先后来排了，因为一个订单可能有多个商品，所以想在一次排列中知道是否能变有货，是不可能的

            // 找到缺货的订单
            $orderQuery = OutboundOrder::query()->where('is_transport', false)
                ->where('user_id', $commodity->user_id)
                ->whereIn('state', [
                    LockableOrder::STATE_WAITING_FOR_SORT,
                    BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX,
                    BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                    BulkOutboundOrder::STATE_UNCHARGED,
                    BulkOutboundOrder::STATE_CHARGING,
                    BulkOutboundOrder::STATE_WAITING_FOR_SHIP,
                    BulkOutboundOrder::STATE_WAITING_FOR_TRACKING,
                    BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
                    BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
                ])
                ->where('stock_sufficiency', false)
                ->where(function ($query) use ($commodity, $availableCount) {
                    $query->whereHas('items', function ($query) use ($commodity, $availableCount) {
                        $query->where('commodity_id', $commodity->id)
                            ->where('count', '<=', $availableCount);
                    })
                        ->orWhereHas('deliveryItems', function ($query) use ($commodity, $availableCount) {
                            $query->where('commodity_id', $commodity->id)
                                ->where('count', '<=', $availableCount);
                        });
                })->orderBy('confirm_at', 'asc');

            $orders = $orderQuery->get();
            $chunks = $orders->chunk(10);

            foreach ($chunks as $chunk) {
                Helper::writeLog('inventory', 'dispatch OrderLockJob, chunk: ' . json_encode($chunk->pluck('id')->toArray()));
                OrderLockJob::dispatch($chunk->pluck('id')->toArray(), $commodity, $this->batchUuidAndUsers)
                    ->onQueue($queue);
            }
        }

        // 此外，可能还有一些订单，在总库存层面是充足的，但是未有锁定库存（比如等待补货状态下），也许此次库存增加，其可以生成下架方案了，尝试对其锁库存生成下架方案；
        Helper::writeLog('item_lock', "relock item in available increase job, commodity_id: {$commodity->id}, warehouse_id: {$this->warehouseId}");
        $orders = OutboundOrder::query()->where('user_id', $commodity->user_id)
            ->where('is_transport', false)
            ->whereIn('state', [
                LockableOrder::STATE_WAITING_FOR_SORT,
                BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX,
                BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
            ])
            ->where('stock_sufficiency', true) // 必须要订单所有 sku 都库存充足。如果是增加库存的操作，如上架/撤回订单，该脚本的前面的逻辑会将订单置为库存充足
            ->where(function ($query) use ($commodity) {
                $query->whereHas('items', function ($query) use ($commodity) {
                    $query->where('commodity_id', $commodity->id)
                        ->where(function ($query) {
                            $query->whereNull('lock_status')
                                ->orWhere('lock_status', '!=', OrderItem::SKU_SUFFINCIENCY);
                        });
                })->orWhereHas('deliveryItems', function ($query) use ($commodity) {
                    $query->where('commodity_id', $commodity->id)
                        ->where(function ($query) {
                            $query->whereNull('lock_status')
                                ->orWhere('lock_status', '!=', OrderItem::SKU_SUFFINCIENCY);
                        });
                });
            })->orderBy('confirm_at', 'asc')->get();
        $chunks = $orders->chunk(10);
        foreach ($chunks as $orders) {
            OrderBacklogLockJob::dispatch($orders->pluck('id')->toArray(), $this->batchUuidAndUsers)
                ->onQueue($queue);
        }
    }
}
