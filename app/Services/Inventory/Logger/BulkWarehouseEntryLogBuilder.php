<?php

namespace App\Services\Inventory\Logger;


use App\BulkCommodity;
use App\InventoryLog;
use App\ModelLogCopy;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\BulkWarehouseEntryManager;

/**
 * 大宗头程上架日志
 */
class BulkWarehouseEntryLogBuilder extends LogBuilder
{

    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY;

    public BulkWarehouseEntryManager $manager;

    /**
     * @param BulkWarehouseEntryManager $manager
     * @return $this
     */
    public function setManager(BulkWarehouseEntryManager $manager)
    {
        $this->manager = $manager;
        return $this;
    }

    public function saveLog()
    {
        /** @var  BulkWarehouseManager $warehouseManager */
        $warehouseManager = $this->manager->getBulkWarehouseManager();
        $containerIds = collect($warehouseManager->changedStorages)->pluck('container_id')->all();
        $manager = $this->manager;
        foreach ($warehouseManager->changedCount as $changed) {
            $meta = $this->manager->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];
            /** @var BulkCommodity $commodity */
            $commodity = $changed['commodity'];

            $logger = new ModelLogger();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $changed['type'] == InventoryLog::METHOD_PUTAWAY && $logger->setAddQuantity($changed['count']);
            $changed['type'] == InventoryLog::METHOD_OUTBOUND && $logger->setDeduceQuantity($changed['count']);
            $meta = array_merge([
                'commodity_id' => $commodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'container_id' => $containerIds
            ], $meta);
            $logger->setMeta($meta);
            $logger->setWarehouseId($changed['warehouseId']);
            $logger->setBulkCommodity($commodity);
            $logger->setContainerId(implode(',', $containerIds));
            $params = $logger->buildLog();
            $params = array_merge([
                "entry_no" => $meta['entry_no'],
                "entry_id" => $meta['entry_id'],
            ], $params);

            $log = ModelLogCopy::build($params);
            $commodity->logsCopy()->save($log);
        }
    }
}
