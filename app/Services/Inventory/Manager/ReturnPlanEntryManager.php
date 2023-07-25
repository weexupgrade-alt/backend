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
        $tracking = $this->inventoryable->trackingNumber();
        $userId = $this->inventoryable->userId();
        $type = $this->inventoryable->storageType();

        $this->loggerBuilder->setMeta(is_array($this->meta) ? $this->meta : [$this->meta]); /** @phpstan-ignore-line */

        $containers = collect($this->bulkWarehouseManager->changedStorages)->pluck('container_id')->all();
        $containerIds = collect($this->bulkWarehouseManager->changedStorages)->pluck('id')->all();

        foreach ($this->bulkWarehouseManager->changedCount as $changed) {
            $params = [
                'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                'meta' => [
                    'change-type' =>  InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY,
                    'container_id' => $containerIds,
                    'container' => $containers,
                    'warehouse_id' => $this->result->warehouse_id,
                    'box' => $tracking,
                    'user_id' => $userId,
                    'type' => $type,
                ],
                'warehouse_id' => $this->result->warehouse_id,
                'change_method' => InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY,
                'container_id' => implode(',', $containerIds),
                'container' => implode(',', $containers),
                'add_quantity'  => $changed['type']  == InventoryLog::METHOD_PUTAWAY ? $changed['count'] : 0,
                'deduce_quantity'  => $changed['type']  == InventoryLog::METHOD_OUTBOUND ? $changed['count'] : 0,
                'before_quantity' => $changed['beforeCount'],
                'after_quantity' => $changed['afterCount'],
                'commodity_id' => $changed['commodity']->id,
                'commodity_name' => $changed['commodity']->declareChineseName,
                'commodity_barcode' => $changed['commodity']->barCode,
                'user_id' => $changed['commodity']->user_id,
            ];
            $this->loggerBuilder->setOldLog($params);
        }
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
