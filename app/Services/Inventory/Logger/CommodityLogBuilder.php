<?php

namespace App\Services\Inventory\Logger;


use App\BulkCommodity;
use App\Commodity;
use App\InventoryLog;
use App\BulkWarehouseInventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\CommodityManager;
use App\Services\SnowflakeService;

/**
 * 一般产品转大宗产品日志
 */
class CommodityLogBuilder extends LogBuilder
{

    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY;

    public CommodityManager $manager;

    /**
     * @param CommodityManager $manager
     * @return $this
     */
    public function setManager(CommodityManager $manager)
    {
        $this->manager = $manager;
        return $this;
    }

    public function saveLog()
    {
        /** @var  BulkWarehouseManager $warehouseManager */
        $warehouseManager = $this->manager->getBulkWarehouseManager();
        $containerIds = collect($warehouseManager->changedStorages)->pluck('id')->all();
        $containers = collect($warehouseManager->changedStorages)->pluck('container_id')->all();

        $manager = $this->manager;
        /** @var Commodity $commodity */
        $commodity = $manager->getInventoryable();
        foreach ($warehouseManager->changedCount as $changed) {
            $meta = $this->manager->getMeta(true);
            $meta = is_array($meta) ? $meta : [$meta];
            /** @var BulkCommodity $bulkCommodity */
            $bulkCommodity = $changed['commodity'];

            $logger = new BulkWarehouseInventoryLogger();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $logger->setBeforeQuantity($changed['beforeCount']);
            $changed['type'] == InventoryLog::METHOD_PUTAWAY && $logger->setAddQuantity($changed['count']);
            $changed['type'] == InventoryLog::METHOD_OUTBOUND && $logger->setDeduceQuantity($changed['count']);
            $meta = array_merge([
                'commodity_id' => $bulkCommodity->id,
                'from_commmodity_id' => $commodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'container_id' => $containerIds,
                'container'=>$containers
            ], $meta);
            $logger->setMeta($meta);
            $logger->setWarehouseId($manager->getExternalData()['warehouse_id']);
            $logger->setBulkCommodity($bulkCommodity);
            $logger->setContainerId(implode(',', $containerIds));
            $logger->setContainers(implode(',', $containers));
            $params = $logger->buildLog();

            $log = BulkWarehouseInventoryLog::build($params);
            $bulkCommodity->logs()->save($log);
        }
    }
}
