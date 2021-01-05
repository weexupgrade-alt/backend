<?php

namespace App\Services\Inventory\Manager;

use App\BulkWarehouseBox;
use App\ModelLog;
use App\Services\Inventory\BulkWarehouseManager;

class BulkWarehouseEntryManager extends InventoryManager
{
    // 库存变更业务: 大宗产品 头程入库
    public function __construct(BulkWarehouseBox $box)
    {
        $this->inventoryable = $box;
    }

    public function saveInventoryLog()
    {
        foreach ($this->bulkWarehouseManager->changedCount as $changed) {
            $meta = is_array($this->meta) ? $this->meta : [$this->meta];
            $log = ModelLog::build(
                'bulk-commodity-storage-change',
                array_merge([
                    'commodity_id' => $changed['commodity']->id,
                    'before_count' => $changed['beforeCount'],
                    'after_count' => $changed['afterCount']
                ], $meta),
                $changed['warehouseId']
            );
            $changed['commodity']->logs()->save($log);
        }
    }

    public function saveInventories()
    {
        $this->bulkWarehouseManager = new BulkWarehouseManager($this->inventoryable);
        $res = $this->bulkWarehouseManager->putAway();
        $this->result = $this->bulkWarehouseManager->changedStorages[0];
        return $res;
    }
}
