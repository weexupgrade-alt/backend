<?php

namespace App\Services\Inventory\Logger;


class WarehousePutAwayLogBuilder extends InventoryLogger
{


    public function saveLog()
    {
        $this->setLogData($this->buildLog());
        $this->logModel->create($this->getLogData());

        $this->clearLogData();
    }

}
