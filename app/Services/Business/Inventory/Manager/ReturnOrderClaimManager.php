<?php

namespace App\Services\Business\Inventory\Manager;

use App\Commodity;
use App\InventoryLog;
use App\Services\Business\Inventory\WarehouseManager;

class ReturnOrderClaimManager extends InventoryManager
{
    // 库存变更业务: 一般产品 退件认领
    public function __construct(Commodity $commidity)
    {
        $this->inventoryable = $commidity;
        $this->inventoryChangeCount = $commidity->transferCount;
    }

    public function saveInventories()
    {
        $this->warehouseManager = new WarehouseManager();
        $this->result = $this->warehouseManager->putAway(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            InventoryLog::CHANGE_METHOD_RETURN_CLAIM,
            $this->getMeta(),
            null,
            null,
            $this->getContainerId(),
            $this->getStorageArea(),
            $this->getMaxcount(),
        );

        return $this->result;
    }
}
