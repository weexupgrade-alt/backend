<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\WarehouseManager;
use App\Warehouse;
use App\WarehousesStorage;

class BulkReturnErrorMatchedManager extends InventoryManager
{
    // 库存变更业务: 大宗异常货物认领
    public function __construct(Commodity|BulkCommodity $bulkCommodity)
    {
        $this->inventoryable = $bulkCommodity;
        $this->inventoryChangeCount = $bulkCommodity->transferCount;
    }

    public function saveInventories()
    {
        $this->warehouseManager = new WarehouseManager();
        $sourceId = isset($this->externalData['source_id']) ? $this->externalData['source_id'] : null;
        $storageBatch = $this->externalData['storageBatch'];
        $now = $this->externalData['now'];
        $containerType = $this->externalData['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT;
        $this->result = $this->warehouseManager->putAway(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            WarehousesStorage::CHANGE_METHOD_RETURN_PLAN_ERROR_CLAIM,
            $this->getMeta(),
            null,
            $sourceId,
            $this->getContainerId(),
            $this->getStorageArea(),
            $this->getMaxcount(),
            $storageBatch,
            $now,
            $containerType
        );

        return $this->result;
    }
}
