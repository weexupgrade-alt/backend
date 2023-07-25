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
class ReturnPlanEntryLogBuilder extends BulkWarehouseInventoryBuilder
{
    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY;

    protected BulkWarehouseBox $box;

    protected $meta;

    /**
     * @return mixed
     */
    public function getMeta()
    {
        return $this->meta;
    }

    /**
     * @param mixed $meta
     */
    public function setMeta($meta): void
    {
        $this->meta = $meta;
    }

    /**
     * @return BulkWarehouseBox
     */
    public function getBox(): BulkWarehouseBox
    {
        return $this->box;
    }

    /**
     * @param BulkWarehouseBox $box
     */
    public function setBox(BulkWarehouseBox $box): void
    {
        $this->box = $box;
    }


    public function saveLog()
    {
        $bulkWarehouseBox = $this->getBox();
        $tracking = $bulkWarehouseBox->trackingNumber();
        $userId = $bulkWarehouseBox->userId();
        $type = $bulkWarehouseBox->storageType();

        $containerIds = collect($this->changedStorages)->pluck('id')->all();
        $containers = collect($this->changedStorages)->pluck('container_id')->all();

        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->changedLog as $key => $logger) {
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $meta = array_merge($this->getMeta(), [
                'change-type' => InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY,
                'container_id' => $containerIds,
                'container' => $containers,
                'warehouse_id' => $logger->getWarehouseId(),
                'box' => $tracking,
                'user_id' => $userId,
                'type' => $type,
            ]);
            $logger->setMeta($meta);
            $logger->setContainerId(implode(',', $containerIds));
            $logger->setContainers(implode(',', $containers));
            $logger->setEntryId($meta['entry_id']);
            $logger->setEntryNo($meta['entry_no']);

            $log = BulkWarehouseInventoryLog::build($logger->buildLog());
            $this->changedStorages[0]->bulkWarehouseLogs()->save($log);

            $this->checkAndSaveOld($log, $this->oldLog[$key], $this->changedStorages[0]);
        }
    }
}
