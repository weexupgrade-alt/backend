<?php

namespace App\Services\Inventory\Manager;

use App\BulkWarehouseBox;
use App\InventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkWarehouseOutboundLogBuilder;

class BulkScatteredOutboundManager extends InventoryManager
{
    // 库存变更业务: 大宗零星下架「指定储位」
    public function __construct(BulkWarehouseBox $box)
    {
        $this->inventoryable = $box;
        $this->loggerBuilder = new BulkWarehouseOutboundLogBuilder();
    }

    public function saveInventoryLog()
    {
        /** @var BulkWarehouseOutboundLogBuilder $loggerBuilder */
        $loggerBuilder = $this->loggerBuilder;
        $loggerBuilder->setMeta(is_array($this->meta) ? $this->meta : [$this->meta]);
        $loggerBuilder->saveLog();
    }

    public function saveInventories()
    {
        /** @var BulkWarehouseBox $bulkWarehouseBox */
        $bulkWarehouseBox = $this->inventoryable;

        $inventoryManager = new BulkWarehouseManager();
        //$inventoryManager->setLogBuilder($this->loggerBuilder);
        return $inventoryManager->outbound();
    }
}
