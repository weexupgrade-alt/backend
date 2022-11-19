<?php

namespace App\Services\Inventory\Logger;


use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\Commodity;
use App\InventoryLog;
use App\ModelLogCopy;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\CommodityManager;
use App\Services\Inventory\Manager\ReturnOrderManager;
use App\Services\Inventory\Manager\ReturnPlanEntryManager;
use App\Services\Inventory\WarehouseManager;
use App\Services\SnowflakeService;

class ReturnPlanEntryLogBuilder extends LogBuilder
{


    public ReturnPlanEntryManager $manager;

    /**
     * @param ReturnPlanEntryManager $manager
     * @return $this
     */
    public function setManager(ReturnPlanEntryManager $manager)
    {
        $this->manager = $manager;
        return $this;
    }

    public function saveLog()
    {
        /** @var  BulkWarehouseManager $warehouseManager */
        $warehouseManager = $this->manager->getBulkWarehouseManager();
        $manager = $this->manager;
        /** @var BulkWarehouseBox $BulkWarehouseBox */
        $bulkWarehouseBox = $manager->getInventoryable();
        $tracking = $bulkWarehouseBox->trackingNumber();
        $userId = $bulkWarehouseBox->userId();
        $type = $bulkWarehouseBox->storageType();

        $containers = collect($warehouseManager->changedStorages)->pluck('container_id')->all();
        $containerIds = collect($warehouseManager->changedStorages)->pluck('id')->all();

        foreach ($warehouseManager->changedCount as $changed) {
            $params = [
                'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                'meta' => [
                    'change-type' => InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY,
                    'container_id' => $containerIds,
                    'container' => $containers,
                    'warehouse_id' => $manager->result->warehouse_id,
                    'box' => $tracking,
                    'user_id' => $userId,
                    'type' => $type,
                ],
                'warehouse_id' => $manager->result->warehouse_id,
                'change_method' => InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY,
                'container_id' => implode(',', $containerIds),
                'container' => implode(',', $containers),
                'add_quantity' => $changed['type'] == InventoryLog::METHOD_PUTAWAY ? $changed['count'] : 0,
                'deduce_quantity' => $changed['type'] == InventoryLog::METHOD_OUTBOUND ? $changed['count'] : 0,
                'before_quantity' => $changed['beforeCount'],
                'after_quantity' => $changed['afterCount'],
                'commodity_id' => $changed['commodity']->id,
                'commodity_name' => $changed['commodity']->declareChineseName,
                'commodity_barcode' => $changed['commodity']->barCode,
                'user_id' => $changed['commodity']->user_id,
                'request_id' => SnowflakeService::getInstance()->getRequestId()
            ];

            $log = ModelLogCopy::build($params);
            $manager->result->logsCopy()->save($log);
        }
    }
}
