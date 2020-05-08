<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\ModelLog;
use App\Services\Inventory\BulkWarehouseManager;

class ReturnPlanErrorManager extends ReturnPlanEntryManager
{
    // 库存变更业务: 大宗产品 异常货物上架
    public function __construct(BulkCommodity $bulkCommodity)
    {
        $this->inventoryable = $bulkCommodity;
        $this->inventoryChangeCount = $bulkCommodity->transferCount;
    }

    public function saveInventoryLog()
    {
        foreach ($this->bulkWarehouseManager->changedCount as $changed) {
            $meta = is_array($this->meta) ? $this->meta : [$this->meta];
            $log = ModelLog::build('bulk-commodity-storage-change', array_merge([
                'commodity_id' => $this->inventoryable->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount']
            ], $meta), $this->externalData['warehouse_id']);
            $this->inventoryable->logs()->save($log);
        }
    }

    public function saveInventories()
    {
        $box = BulkWarehouseBox::putAwayBuild(
            [
                'commodity' => $this->inventoryable,
                'count' => $this->inventoryChangeCount
            ],
            $this->externalData['warehouse_id'],
            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
            $this->externalData['tracking']
        );

        $this->bulkWarehouseManager = new BulkWarehouseManager($box);
        $this->result = $this->bulkWarehouseManager->putAway();

        return $this->result;
    }
}
