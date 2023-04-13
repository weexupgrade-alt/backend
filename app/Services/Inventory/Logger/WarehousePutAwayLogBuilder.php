<?php

namespace App\Services\Inventory\Logger;


class WarehousePutAwayLogBuilder extends WarehouseInventoryLogger
{


    public function saveLog()
    {
        $this->setLogData($this->buildLog());
        $logData = $this->getLogData();
        $this->logModel->create($logData);
        $this->saveToOld();
        $this->clearLogData();
    }

}
