<?php

namespace App\Services\Inventory\Logger;


use App\InventoryLog;
use App\BulkWarehouseInventoryLog;

/**
 * 大宗零星上架日志
 */
class BulkScatteredPutAwayLogBuilder extends BulkWarehouseInventoryBuilder
{

    protected $event = InventoryLog::EVENT_BULK_SCATTERED_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY;

    public function setEvent($event)
    {
        $this->event = $event;
    }


    public function saveLog()
    {
        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->getChangedLog() as $key => $logger) {
            $commodity = $logger->getBulkCommodity();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $params = $logger->buildLog();

            $log = BulkWarehouseInventoryLog::build($params);
            $commodity->warehouseLogs()->save($log);

            $this->checkAndSaveOld($log, $this->oldLog[$key], $commodity);
        }
    }
}
