<?php

namespace App\Services\Inventory\Logger;

use App\Services\SnowflakeService;
use Redis;

abstract class LoggerBuilder
{

    protected static self $instance;

    protected string $table;

    public string $requestId;

    private string $logCacheKey;

    public array $logData = [];

    /** @var Redis $cache */
    protected $cache;

    public function __construct()
    {
        $this->init();
    }

    public function init()
    {
        $this->cache = Redis::connection()->client();
        $this->requestId = SnowflakeService::getInstance()->getRequestId();
        $model = $this->table;
        $this->logCacheKey = "logCache:{$model}:$this->requestId";
        $this->setLogData(['request_id' => $this->requestId]);
    }

    public function getTableName()
    {
        return $this->table;
    }


    protected function setLogData(array $logData)
    {
        $this->logData = $this->getLogData();
        $this->logData = array_merge($this->logData, $logData);
        $this->cache->setex($this->logCacheKey, 86400, json_encode($this->logData));
    }

    public function getLogData()
    {
        if ($data = $this->cache->get($this->logCacheKey)) {
            return json_decode($data, true);
        }
        return [];
    }

    public function clearLogData()
    {
        $this->cache->del($this->logCacheKey);
        $this->logData = [];
    }

}
