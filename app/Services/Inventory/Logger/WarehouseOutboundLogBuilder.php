<?php

namespace App\Services\Inventory\Logger;


class WarehouseOutboundLogBuilder extends WarehouseInventoryLogger
{


    public function saveLog()
    {
        $this->setLogData($this->buildLog());
        $this->logModel->create($this->getLogData());
        $this->saveToOld();
        $this->clearLogData();
    }

}
