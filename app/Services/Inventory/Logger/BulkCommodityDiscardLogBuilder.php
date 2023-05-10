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


    public function saveLog()
    {
        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->getChangedLog() as $key => $logger) {
            $commodity = $logger->getBulkCommodity();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);

            $meta = [
                'commodity_id' => $commodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'container_id' => $logger->getContainerId(),
                'change-type' => 'discard',
            ];
            $meta = array_merge($meta, $logger->getMeta());
            $logger->setMeta($meta);

            $log = BulkWarehouseInventoryLog::build($logger->buildLog());
            $container = BulkWarehouseStorage::find($logger->getContainerId());
            $container->bulkWarehouseLogs()->save($log);

            $this->checkAndSaveOld($log, $this->oldLog[$key], $container);
        }
    }
}
