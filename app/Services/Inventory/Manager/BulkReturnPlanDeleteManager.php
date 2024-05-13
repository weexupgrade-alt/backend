<?php

namespace App\Services\Inventory\Manager;

use App\BulkWarehouseBox;
use App\InventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkWarehouseOutboundLogBuilder;

class BulkReturnPlanDeleteManager extends InventoryManager
{
    // 库存变更业务: 大宗退仓入库删除指定 Tracking
    public function __construct(BulkWarehouseBox $box)
    {
        $this->inventoryable = $box;
        $this->loggerBuilder = new BulkWarehouseOutboundLogBuilder('container', InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE);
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

        $inventoryManager = new BulkWarehouseManager($bulkWarehouseBox);
        $inventoryManager->setLogBuilder($this->loggerBuilder);
        return $inventoryManager->outbound();
    }
}
