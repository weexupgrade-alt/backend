<?php

namespace App\Services\Inventory\Manager;

use App\BulkWarehouseBox;
use App\InventoryLog;
use App\ModelLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\ReturnPlanEntryLogBuilder;

class ReturnPlanEntryManager extends InventoryManager
{
    // 库存变更业务: 大宗产品 退仓入库
    public function __construct(BulkWarehouseBox $warehouseBox)
    {
        $this->inventoryable = $warehouseBox;
        $this->loggerBuilder = new ReturnPlanEntryLogBuilder();
    }

    public function saveInventoryLog()
    {
        $this->loggerBuilder->setBox($this->inventoryable);
        /** @var ReturnPlanEntryLogBuilder $this->loggerBuilder */
        $this->loggerBuilder->setMeta(is_array($this->meta) ? $this->meta : [$this->meta]); /** @phpstan-ignore-line */
        $this->loggerBuilder->saveLog();
    }

    public function saveInventories()
    {
        $this->bulkWarehouseManager = new BulkWarehouseManager($this->inventoryable);
        $this->bulkWarehouseManager->setLogBuilder($this->loggerBuilder);
        $res = $this->bulkWarehouseManager->putAway();
        $this->result = $this->bulkWarehouseManager->changedStorages[0];
        return $res;
    }
}
