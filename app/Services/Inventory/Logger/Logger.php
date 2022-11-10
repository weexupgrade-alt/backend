<?php

namespace App\Services\Inventory\Logger;

use App\Services\SnowflakeService;
use Redis;

abstract class Logger
{

    protected static self $instance;

    protected string $table;

    public string $requestId;

    protected string $logCacheKey;

    public array $logData = [];

    /** @var Redis $cache */
    protected $cache;

    protected function __construct()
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

    public static function getInstance()
    {
        if (empty(self::$instance)) {
            self::$instance = new (get_called_class());
            self::$instance->logModel = new (self::$instance->getTableName());
        }
        return self::$instance;
    }

    public function getTableName()
    {
        return $this->table;
    }


    /**
     * 跨服务数据传递
     * @param array $logData
     * @return void
     * @throws \RedisException
     */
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

    public function saveLog()
    {
        $this->setLogData($this->buildLog());
        $this->logModel->create($this->getLogData());
        $this->clearLogData();
    }

}
