<?php

namespace App\Services\Business\Inventory\Logger;

use App\Services\Global\SnowflakeService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Redis;
use App\Helper;

abstract class Logger
{
    public Model $logModel;

    public static self $instance;

    protected string $table;

    public string $requestId;

    protected string $logCacheKey;

    public array $logData = [];

    // 旧表数据
    public array $oldLogData = [];

    /**
     * @var Redis $cache
     */
    protected $cache;

    public function __construct()
    {
        $this->init();
    }

    public function init()
    {
        $this->cache = Redis::connection()->client();
        $this->requestId = SnowflakeService::getInstance()->getRequestId();
        $model = self::class;
        $this->logCacheKey = Helper::REDIS_KEY_PREFIX . "logCache:{$model}:$this->requestId" . uniqid("", true) . getmypid();
        $this->setLogData(['request_id' => $this->requestId]);
    }

    public static function getInstance()
    {
        // note: 在通过脚本跑任务，单例模式下，写入多个出入库日志时，会导致一些数据叠加。
        // 所以脚本运行时不用单例
        if (empty(self::$instance) || app()->runningInConsole()) {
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
     * @param  array $logData
     * @return void
     * @throws \RedisException
     */
    protected function setLogData(array $logData)
    {
        $this->logData = $this->getLogData();
        $this->logData = array_merge($this->logData, $logData);
        /**
         * @psalm-suppress UndefinedMethod
         */
        $this->cache->setex($this->logCacheKey, 86400, json_encode($this->logData));
    }

    public function getLogData()
    {
        /**
         * @psalm-suppress UndefinedMethod
         */
        if ($data = $this->cache->get($this->logCacheKey)) {
            return json_decode($data, true);
        }
        return [];
    }

    public function clearLogData()
    {
        /**
         * @psalm-suppress UndefinedMethod
         */
        $this->cache->del($this->logCacheKey);
        $this->logData = [];
    }

    public function saveLog()
    {
        $this->setLogData($this->buildLog());
        $this->setLogData(['request_id' => $this->requestId]);
        $this->logModel->create($this->getLogData());
        $this->clearLogData();
    }
}
