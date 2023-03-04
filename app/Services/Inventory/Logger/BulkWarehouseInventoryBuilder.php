<?php

namespace App\Services\Inventory\Logger;


use App\BulkCommodity;
use App\BulkWarehouseInventoryLog;
use App\Services\SnowflakeService;

class BulkWarehouseInventoryBuilder
{

    protected string $requestId;

    public $changedLog = [];

    public $changedStorages = [];

    public function __construct()
    {
        $this->requestId = SnowflakeService::getInstance()->getRequestId();
    }

    /**
     * @return array
     */
    public function getChangedLog(): array
    {
        return $this->changedLog;
    }

    /**
     * @param BulkWarehouseInventoryLogger $changedLog
     */
    public function setChangedLog(BulkWarehouseInventoryLogger $changedLog): void
    {
        $this->changedLog[] = $changedLog;
    }

    /**
     * @return array
     */
    public function getChangedStorages(): array
    {
        return $this->changedStorages;
    }

    /**
     * @param array $changedStorages
     */
    public function setChangedStorages(array $changedStorages): void
    {
        $this->changedStorages = $changedStorages;
    }



}
