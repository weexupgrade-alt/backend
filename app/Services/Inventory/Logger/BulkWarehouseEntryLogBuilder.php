<?php

namespace App\Services\Inventory\Logger;

use App\BulkCommodity;
use App\InventoryLog;
use App\BulkWarehouseInventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\BulkWarehouseEntryManager;

/**
 * 大宗头程上架日志
 */
class BulkWarehouseEntryLogBuilder extends BulkWarehouseInventoryBuilder
{
    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY;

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


    public function saveLog()
    {
        $containerIds = collect($this->changedStorages)->pluck('id')->all();
        $containers = collect($this->changedStorages)->pluck('container_id')->all();
        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->changedLog as $key => $logger) {
            $meta = $this->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];
            $commodity = $logger->getBulkCommodity();

            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $meta = array_merge([
                'commodity_id' => $commodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'container_id' => $containerIds,
                'container' => $containers
            ], $meta);
            $logger->setMeta($meta);
            $logger->setContainerId(implode(',', $containerIds));
            $logger->setContainers(implode(',', $containers));
            $logger->setEntryNo($meta['entry_no']);
            $logger->setEntryId($meta['entry_id']);
            $params = $logger->buildLog();

            $log = BulkWarehouseInventoryLog::build($params);
            $commodity->warehouseLogs()->save($log);

            $this->checkAndSaveOld($log, $this->oldLog[$key], $commodity);
        }
    }
}
