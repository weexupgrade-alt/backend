<?php

namespace App\Services\Inventory\Manager;

use App\BulkWarehouseBox;
use App\InventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkWarehousePutAwayLogBuilder;

class BulkScatteredPutAwayManager extends InventoryManager
{
    private string $type;

    // 库存变更业务: 大宗零星上架「指定储位、不定指定储位」、大宗零星下架「指定储位」
    public function __construct(BulkWarehouseBox $box, string $type)
    {
        $this->inventoryable = $box;
        $this->loggerBuilder = new BulkWarehousePutAwayLogBuilder('commodity', InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, InventoryLog::EVENT_BULK_SCATTERED_CHANGE, InventoryLog::EVENT_BULK_SCATTERED_CHANGE);
        $this->type = $type;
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

        if ('putAway' == $this->type) {
            return $inventoryManager->putAway();
        } elseif ('outbound' == $this->type) {
            return $inventoryManager->outbound();
        }
    }
}
