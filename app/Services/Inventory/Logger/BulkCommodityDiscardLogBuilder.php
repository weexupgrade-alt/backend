<?php

namespace App\Services\Inventory\Logger;

use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\BulkWarehouseInventoryLog;

/**
 * 大宗弃置日志
 */
class BulkCommodityDiscardLogBuilder extends BulkWarehouseInventoryBuilder
{
    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD;
    protected $meta;

    /**
     * getMeta
     * @return mixed
     */
    public function getMeta()
    {
        return $this->meta;
    }

    /**
     * setMeta
     * @param mixed $meta
     * @return void
     */
    public function setMeta($meta): void
    {
        $this->meta = $meta;
    }


    public function saveLog()
    {
        $containers = collect($this->changedStorages)->pluck('container_id')->all();
        $boxIds = collect($this->changedStorages)->pluck('boxId')->all();
        $itemIds = collect($this->changedStorages)->pluck('itemId')->all();
        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->getChangedLog() as $logger) {
            $commodity = $logger->getBulkCommodity();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $meta = $this->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];
            $meta = array_merge([
                'commodity_id' => $commodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'container_id' => $containers,
                'change-type' => 'discard',
                'boxIds' => implode(',', $boxIds),
                'itemIds' => implode(',', $itemIds),
            ], $meta);
            $logger->setMeta($meta);
            $logger->setContainerId(implode(',', $containers));
            $logger->setContainers(implode(',', $containers));
            $log = BulkWarehouseInventoryLog::build($logger->buildLog());
            $container = BulkWarehouseStorage::find($logger->getContainerId());
            $container->bulkWarehouseLogs()->save($log);
        }
    }
}
