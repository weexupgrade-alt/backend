<?php

namespace App\Services\Inventory\Logger;

use App\Services\SnowflakeService;
use Carbon\Carbon;

class BulkCommodityLogBuilder extends ModelLogger
{

    public array $logData = [];

    public static function getInstance()
    {
        $model =  new self();
        $model->logModel = new ($model->getTableName());
        return $model;
    }

    // public function buildLog()
    // {
    //     $log = parent::buildLog();
    //     $log['id'] = SnowflakeService::getInstance()->snowflake->id();
    //     $log['created_at'] = Carbon::now();
    //     $log['updated_at'] = Carbon::now();
    //     $log['request_id'] = $this->requestId;
    //     return $log;
    // }

    public function saveLog()
    {
        $logData = $this->buildLog();
        $log = $this->logModel->build($logData);
        $this->getBulkCommodity()->logsCopy()->save($log);
    }
}
