<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\InventoryLog;
use App\ModelLog;
use App\ReturnPlanEntryBox;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkWarehousePutAwayLogBuilder;
use App\Services\Inventory\WarehouseManager;
use App\Warehouse;
use Carbon\Carbon;

class ReturnPlanErrorManager extends InventoryManager
{
    // 库存变更业务: 大宗产品 异常货物上架
    public function __construct(Commodity $bulkCommodity)
    {
        $this->inventoryable = $bulkCommodity;
        //$this->inventoryChangeCount = $bulkCommodity->transferCount;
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
            $this->externalData['count'],
            BulkWarehouseStorage::CHANGE_METHOD_RETURN_PLAN_ERROR,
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
