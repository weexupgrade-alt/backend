<?php

namespace App\Services\Inventory\Logger;


use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\Commodity;
use App\InventoryLog;
use App\BulkWarehouseInventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\CommodityManager;
use App\Services\Inventory\Manager\ReturnOrderManager;
use App\Services\Inventory\Manager\ReturnPlanEntryManager;
use App\Services\Inventory\WarehouseManager;
use App\Services\SnowflakeService;

/**
 * 大宗产品退仓入库日志
 */
class ReturnPlanEntryLogBuilder extends LogBuilder
{

    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY;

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

        $containerIds = collect($warehouseManager->changedStorages)->pluck('id')->all();
        $containers = collect($warehouseManager->changedStorages)->pluck('container_id')->all();

        foreach ($warehouseManager->changedCount as $changed) {
            /** @var BulkCommodity $bulkCommodity */
            $bulkCommodity = $changed['commodity'];

            $logger = new BulkWarehouseInventoryLogger();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $logger->setBeforeQuantity($changed['beforeCount']);
            $changed['type'] == InventoryLog::METHOD_PUTAWAY && $logger->setAddQuantity($changed['count']);
            $changed['type'] == InventoryLog::METHOD_OUTBOUND && $logger->setDeduceQuantity($changed['count']);
            $meta = [
                'change-type' => InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY,
                'container_id' => $containerIds,
                'container'=>$containers,
                'warehouse_id' => $manager->result->warehouse_id,
                'box' => $tracking,
                'user_id' => $userId,
                'type' => $type,
            ];
            $logger->setMeta($meta);
            $logger->setWarehouseId($manager->result->warehouse_id);
            $logger->setBulkCommodity($bulkCommodity);
            $logger->setContainerId(implode(',', $containerIds));
            $logger->setContainers(implode(',', $containers));

            $log = BulkWarehouseInventoryLog::build($logger->buildLog());
            $manager->result->bulkWarehouseLogs()->save($log);
        }
    }
}
