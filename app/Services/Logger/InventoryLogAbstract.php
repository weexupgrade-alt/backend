<?php

namespace App\Services\Logger;

use App\Services\SnowflakeService;

abstract class InventoryLogAbstract
{

    public string $requestId;

    public array $logData = [];


    public function init()
    {
        $this->requestId = SnowflakeService::getRequestId();
        $this->setLogData(['request_id' => $this->requestId]);
    }


    public function setLogData(array $logData)
    {
        return $this->logData = array_merge($this->logData, $logData);
    }

}
