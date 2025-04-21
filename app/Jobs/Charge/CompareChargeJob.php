<?php

namespace App\Jobs\Charge;

use App\InboundOrder;
use App\PutawayWarehouseCommodityBatch;
use App\Services\Business\Charge\Manager\BulkTransportStorageHistoryManager;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\Services\Business\Charge\Manager\PutCommodityBatchManager;
use App\Services\Business\Charge\Manager\ReturnBulkStorageHistoryManager;
use App\WarehouseStorage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CompareChargeJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    protected $chargeable;
    protected $originTotalPrice;
    protected $meta;

    public $manager;

    /**
     * Create a new job instance.
     *
     * @param object $chargeable
     * @param float $originTotalPrice
     * @param array $meta
     * @return void
     */
    public function __construct($chargeable, $originTotalPrice, $meta = [])
    {
        $this->chargeable = $chargeable;
        $this->originTotalPrice = $originTotalPrice ?? 0; /** @phpstan-ignore-line */
        $this->meta = $meta;
    }

    /**
     * Execute the job.
     */
    public function handle()
    {
        if (!$this->chargeable) {
            return 0;
        }
        if (get_class($this->chargeable) == InboundOrder::class) {
            $this->chargeable->setChargeType(InboundOrder::CHARGE_UNLOADING);
        }
        if ($this->chargeable instanceof PutawayWarehouseCommodityBatch && $this->chargeable->parentBatch && $this->chargeable->parentBatch->source == WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY) {
            // 退仓扣费 Manager 和 普通仓储 chargeable 对象相同，需要单独处理
            $this->manager = new ReturnBulkStorageHistoryManager($this->chargeable);
        } else {
            // 通常情况通过 chargeable 获取 Manager
            $this->manager = $this->chargeable->getChargeManager();
        }
        if (in_array(get_class($this->manager), [PutCommodityBatchManager::class,ReturnBulkStorageHistoryManager::class, BulkTransportStorageHistoryManager::class,])) {
            // 设置扣费周期
            $this->manager->setChargeTerm(ChargeManager::CHARGE_TERM_PERIODICALLY);
        }
        $this->manager->setMeta($this->meta);
        $this->manager->comparePriceTables($this->originTotalPrice);
        return 0;
    }
}
