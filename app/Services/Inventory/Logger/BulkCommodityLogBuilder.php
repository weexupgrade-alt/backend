<?php

namespace App\Services\Inventory\Logger;

use App\BulkCommodity;
use App\InventoryLog;
use App\ModelLogCopy;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\BulkCommodityManager;

/**
 * 大宗转小包日志
 */
class BulkCommodityLogBuilder extends LogBuilder
{

    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY;

    public BulkCommodityManager $manager;

    protected $modelLoggers = [];

    /**
     * @param BulkCommodityManager $manager
     * @return $this
     */
    public function setManager(BulkCommodityManager $manager)
    {
        $this->manager = $manager;
        return $this;
    }

    public function setLogger(ModelLogger $modelLogger)
    {
        $this->modelLoggers[] = $modelLogger;
    }

    public function saveLog()
    {
        /** @var BulkWarehouseManager $warehouseManager */
        $warehouseManager = $this->manager->getBulkWarehouseManager();
        $containers = collect($warehouseManager->changedStorages)->pluck('container')->all();
        $containerIds = collect($warehouseManager->changedStorages)->pluck('container_id')->all();
        $manager = $this->manager;
        foreach ($warehouseManager->changedCount as $changed) {
            $meta = $this->manager->getMeta(true);
            $logger = new ModelLogger();
            $meta = is_array($meta) ? $meta : [$meta];
            /** @var BulkCommodity $commodity */
            $commodity = $manager->getInventoryable();

            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $logger->setBeforeQuantity($changed['beforeCount']);
            $changed['type'] == InventoryLog::METHOD_PUTAWAY && $logger->setAddQuantity($changed['count']);
            $changed['type'] == InventoryLog::METHOD_OUTBOUND && $logger->setDeduceQuantity($changed['count']);
            $meta = array_merge([
                'commodity_id' => $commodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'container_id' => $containerIds,
                'container' => $containers,
            ], $meta);
            $logger->setMeta($meta);
            $logger->setWarehouseId($manager->getExternalData()['warehouse_id']);
            $logger->setBulkCommodity($commodity);
            $logger->setContainerId(implode(',', $containerIds));
            $logger->setContainers(implode(',', $containers));

            $log = ModelLogCopy::build($logger->buildLog());
            $commodity->logsCopy()->save($log);
        }
    }
}
