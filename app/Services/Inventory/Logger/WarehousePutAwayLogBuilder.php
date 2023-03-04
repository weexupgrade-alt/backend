<?php

namespace App\Services\Inventory\Logger;


class WarehousePutAwayLogBuilder extends WarehouseInventoryLogger
{


    public function saveLog()
    {
        $this->setLogData($this->buildLog());
        $this->logModel->create($this->getLogData());

        $this->clearLogData();
    }

}
