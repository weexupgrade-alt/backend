<?php

namespace App\Services\Inventory\Manager;

use App\BulkStorageBox;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\WarehouseManager;

class BulkReturnPlanDeleteManager extends InventoryManager
{
    // 库存变更业务: 大宗退仓入库删除指定 Tracking
    public function __construct(BulkStorageBox $box)
    {
        $this->inventoryable = $box;
    }

    public function saveInventoryLog()
    {
    }

    public function saveInventories()
    {
        /** @var BulkStorageBox $bulkStorageBox */
        $bulkStorageBox = $this->inventoryable;

        $inventoryManager = new WarehouseManager();
        return $inventoryManager->boxDelete($bulkStorageBox);
    }
}
