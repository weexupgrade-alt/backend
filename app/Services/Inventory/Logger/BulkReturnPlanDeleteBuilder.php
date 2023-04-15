<?php

namespace App\Services\Inventory\Logger;


use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\BulkWarehouseInventoryLog;

/**
 * 退仓入库删除日志
 */
class BulkReturnPlanDeleteBuilder extends BulkWarehouseInventoryBuilder
{

    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE;


    public function saveLog()
    {
        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->getChangedLog() as $key => $logger) {
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);

            $log = BulkWarehouseInventoryLog::build($logger->buildLog());
            $container = BulkWarehouseStorage::find($logger->getContainerId());
            $container->bulkWarehouseLogs()->save($log);

            $this->checkAndSaveOld($log, $this->oldLog[$key], $container);
        }
    }
}
