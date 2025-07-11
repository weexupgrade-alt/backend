<?php

namespace App\Services\Business\Inventory\Logger;

class WarehouseOutboundLogBuilder extends WarehouseInventoryLogger
{
    public function saveLog()
    {
        $this->setLogData($this->buildLog());
        $this->setLogData(['request_id' => $this->requestId]);
        $this->logModel->create($this->getLogData());
        $this->clearLogData();
    }
}
