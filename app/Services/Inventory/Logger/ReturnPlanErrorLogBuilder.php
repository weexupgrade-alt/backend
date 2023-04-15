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


    public function saveLog()
    {
        $containerIds = collect($this->changedStorages)->pluck('id')->all();
        $containers = collect($this->changedStorages)->pluck('container_id')->all();

        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->changedLog as $key => $logger) {
            $bulkCommodity = $logger->getBulkCommodity();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $meta = [
                'action' => 'error-change-bar-code',
                'commodity_id' => $bulkCommodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'container_id' => $containerIds,
                'container' => $containers,
            ];
            $logger->setMeta($meta);
            $logger->setContainerId(implode(',', $containerIds));
            $logger->setContainers(implode(',', $containers));


            $log = BulkWarehouseInventoryLog::build($logger->buildLog());
            $bulkCommodity->warehouseLogs()->save($log);

            $this->checkAndSaveOld($log, $this->oldLog[$key], $bulkCommodity);
        }
    }
}
