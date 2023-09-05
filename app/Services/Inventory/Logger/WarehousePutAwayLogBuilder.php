<?php

namespace App\Services\Inventory\Logger;

class WarehousePutAwayLogBuilder extends WarehouseInventoryLogger
{
    public function saveLog()
    {
        $this->setLogData($this->buildLog());
        $this->setLogData(['request_id' => $this->requestId]);
        $logData = $this->getLogData();
        $this->logModel->create($logData);
        $this->checkAndSaveOld();
        $this->clearLogData();
    }
}
