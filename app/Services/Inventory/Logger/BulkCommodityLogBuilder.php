<?php

namespace App\Services\Inventory\Logger;

use App\BulkCommodity;
use App\InventoryLog;
use App\BulkWarehouseInventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\BulkCommodityManager;

/**
 * 大宗转小包日志
 */
class BulkCommodityLogBuilder extends BulkWarehouseInventoryBuilder
{

    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY;


    protected $modelLoggers = [];


    public function setLogger(BulkWarehouseInventoryLogger $modelLogger)
    {
        $this->modelLoggers[] = $modelLogger;
    }

    public function saveLog()
    {
        $containers = collect($this->getChangedStorages())->pluck('container')->all();
        $containerIds = collect($this->getChangedStorages())->pluck('container_id')->all();
        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->getChangedLog() as $key => $logger) {
            $commodity = $logger->getBulkCommodity();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $meta = [
                'commodity_id' => $commodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'container_id' => $containerIds,
                'container' => $containers,
            ];
            $logger->setMeta($meta);
            $logger->setContainerId(implode(',', $containerIds));
            $logger->setContainers(implode(',', $containers));

            $log = BulkWarehouseInventoryLog::build($logger->buildLog());
            $commodity->warehouseLogs()->save($log);

            $this->checkAndSaveOld($log, $this->oldLog[$key], $commodity);
        }
    }
}
