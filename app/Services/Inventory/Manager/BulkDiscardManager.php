<?php

namespace App\Services\Inventory\Manager;

use App\BulkWarehouseBox;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkCommodityDiscardLogBuilder;

class BulkDiscardManager extends InventoryManager
{
    protected $warehouseId;

    // 库存变更业务: 大宗弃置
    public function __construct(BulkWarehouseBox $box)
    {
        $this->inventoryable = $box;
        $this->loggerBuilder = new BulkCommodityDiscardLogBuilder();
    }

    public function saveInventoryLog()
    {
        /** @var BulkCommodityDiscardLogBuilder $loggerBuilder */
        $loggerBuilder = $this->loggerBuilder;
        $loggerBuilder->setMeta(is_array($this->meta) ? $this->meta : [$this->meta]);
        $loggerBuilder->saveLog();
    }

    public function saveInventories()
    {
        /** @var BulkWarehouseBox $bulkWarehouseBox */
        $bulkWarehouseBox = $this->inventoryable;

        $inventoryManager = new BulkWarehouseManager($bulkWarehouseBox);
        $inventoryManager->setLogBuilder($this->loggerBuilder);

        return $inventoryManager->outbound();
    }
}
