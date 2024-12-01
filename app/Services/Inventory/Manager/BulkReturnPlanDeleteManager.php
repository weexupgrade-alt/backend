<?php

namespace App\Services\Inventory\Manager;

use App\WarehouseStorageBox;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\WarehouseManager;

class BulkReturnPlanDeleteManager extends InventoryManager
{
    // 库存变更业务: 大宗退仓入库删除指定 Tracking
    public function __construct(WarehouseStorageBox $box)
    {
        $this->inventoryable = $box;
    }

    public function saveInventoryLog()
    {
    }

    public function saveInventories()
    {
        /** @var WarehouseStorageBox $bulkStorageBox */
        $bulkStorageBox = $this->inventoryable;

        $inventoryManager = new WarehouseManager();
        return $inventoryManager->boxDelete($bulkStorageBox);
    }
}
