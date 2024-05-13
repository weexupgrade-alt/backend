<?php

namespace App\Services\Inventory\Manager;

use App\BulkWarehouseBox;
use App\InventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkWarehousePutAwayLogBuilder;

class BulkReturnErrorMatchedManager extends InventoryManager
{
    // 库存变更业务: 大宗异常货物认领
    public function __construct(BulkWarehouseBox $box)
    {
        $this->inventoryable = $box;
        $this->loggerBuilder = new BulkWarehousePutAwayLogBuilder('container', InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED);
    }

    public function saveInventoryLog()
    {
        /** @var BulkWarehousePutAwayLogBuilder $loggerBuilder */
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
        return $inventoryManager->putAway();
    }
}
