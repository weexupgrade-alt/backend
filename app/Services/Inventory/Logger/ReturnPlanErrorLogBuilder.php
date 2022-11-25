<?php

namespace App\Services\Inventory\Logger;


use App\BulkCommodity;
use App\InventoryLog;
use App\BulkWarehouseInventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\ReturnPlanErrorManager;
use App\Services\SnowflakeService;

/**
 * 大宗产品异常货物上架日志
 */
class ReturnPlanErrorLogBuilder extends BulkWarehouseInventoryBuilder
{

    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR;

    public ReturnPlanErrorManager $manager;

    /**
     * @param ReturnPlanErrorManager $manager
     * @return $this
     */
    public function setManager(ReturnPlanErrorManager $manager)
    {
        $this->manager = $manager;
        return $this;
    }

    public function saveLog()
    {
        /** @var  BulkWarehouseManager $warehouseManager */
        $warehouseManager = $this->manager->getBulkWarehouseManager();
        $manager = $this->manager;
        /** @var BulkCommodity $bulkCommodity */
        $bulkCommodity = $manager->getInventoryable();
        $containerIds = collect($warehouseManager->changedStorages)->pluck('id')->all();

        foreach ($warehouseManager->changedCount as $changed) {
            $meta = $this->manager->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];

            $logger = new BulkWarehouseInventoryLogger();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $logger->setBeforeQuantity($changed['beforeCount']);
            $changed['type'] == InventoryLog::METHOD_PUTAWAY && $logger->setAddQuantity($changed['count']);
            $changed['type'] == InventoryLog::METHOD_OUTBOUND && $logger->setDeduceQuantity($changed['count']);
            $meta = array_merge([
                'commodity_id' => $bulkCommodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'container_id' => $containerIds,
            ], $meta);
            $logger->setMeta($meta);
            $logger->setWarehouseId($manager->getExternalData()['warehouse_id']);
            $logger->setBulkCommodity($bulkCommodity);
            $logger->setContainerId(implode(',', $containerIds));


            $log = BulkWarehouseInventoryLog::build($logger->buildLog());
            $bulkCommodity->warehouseLogs()->save($log);
        }
    }
}
