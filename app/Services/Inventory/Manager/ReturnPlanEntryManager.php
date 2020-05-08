<?php

namespace App\Services\Inventory\Manager;

use App\BulkWarehouseBox;
use App\ModelLog;
use App\Services\Inventory\BulkWarehouseManager;

class ReturnPlanEntryManager extends InventoryManager
{
    // 库存变更业务: 大宗产品 退仓入库
    public function __construct(BulkWarehouseBox $warehouseBox)
    {
        $this->inventoryable = $warehouseBox;
    }

    public function saveInventoryLog()
    {
        $tracking = $this->inventoryable->trackingNumber();
        $userId = $this->inventoryable->userId();
        $type = $this->inventoryable->storageType();
        $containers = collect($this->bulkWarehouseManager->changedStorages)->pluck('container_id')->all();

        $log = ModelLog::build("bulk-storage-change", [
            'change-type' => 'put-away',
            'container_id' => implode('', $containers),
            'box' => $tracking,
            'user_id' => $userId,
            'type' => $type,
        ], $this->result->warehouse_id);
        $this->result->logs()->save($log);
    }

    public function saveInventories()
    {
        $this->bulkWarehouseManager = new BulkWarehouseManager($this->inventoryable);
        $res = $this->bulkWarehouseManager->putAway();
        $this->result = $this->bulkWarehouseManager->changedStorages[0];
        return $res;
    }
}
