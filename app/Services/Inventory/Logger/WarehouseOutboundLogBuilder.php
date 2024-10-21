<?php

namespace App\Services\Inventory\Logger;

class WarehouseOutboundLogBuilder extends WarehouseInventoryLogger
{
    public function saveLog()
    {
        $this->setLogData($this->buildLog());
        $this->setLogData(['request_id' => $this->requestId]);
        $this->logModel->create($this->getLogData());
        //$this->checkAndSaveOld();
        $this->clearLogData();
    }
}
