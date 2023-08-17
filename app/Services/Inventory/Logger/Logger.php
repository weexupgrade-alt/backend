<?php

namespace App\Services\Inventory\Logger;

use App\Exceptions\LogicException;
use App\Helper;
use App\InventoryLog;
use App\Services\SnowflakeService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Redis;

abstract class Logger
{
    public Model $logModel;

    public static self $instance;

    protected string $table;

    protected bool $saveToOld = false;

    public string $requestId;

    protected string $logCacheKey;

    public array $logData = [];

    // 旧表数据
    public array $oldLogData = [];

    /**
     * @var array
     * 需要检查的字段，以及新旧表的对应关系
     * 新表字段 => 旧表字段
     */
    public $checkColumnNewVsOld = [
        'add_quantity' => 'addQuantity',
        'deduce_quantity' => 'deduceQuantity',
        'before_quantity' => 'beforeQuantity',
        'after_quantity' => 'afterQuantity',
        'container_id' => 'containerId',
        'commodity_id' => 'commodityId',
        'storage_area' => 'storage_area',
        'change_method' => 'changeMethod',
        'remark' => 'remark',
        'total_quantity' => 'total_quantity',
        'warehouse_id' => 'warehouse_id',
        'user_id' => 'user_id',
    ];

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
        $this->logCacheKey = "logCache:{$model}:$this->requestId";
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

    public function setOldLogData(array $logData)
    {
        $this->oldLogData = array_merge($this->oldLogData, $logData);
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

    public function getOldLogData()
    {
        return $this->oldLogData;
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
        Helper::writeLog('debug', 'requestId:' . $this->requestId);
        Helper::writeLog('debug', 'log:' . $this->requestId);
        $this->logModel->create($this->getLogData());
        $this->clearLogData();
    }

    public function checkAndSaveOld()
    {
        if ($this->saveToOld) {
            $newData = $this->getLogData();
            $oldData = $this->getOldLogData();
            Helper::writeLog('warehouses-new-old-log-check', 'new:' . json_encode($newData) . 'old:' . json_encode($oldData));
            foreach ($this->checkColumnNewVsOld as $newColumn => $oldColumn) {
                if ($newData[$newColumn] != $oldData[$oldColumn]) {
                    Helper::writeLog('warehouses-new-old-log-check', 'new:' . json_encode($newData) . 'old:' . json_encode($oldData));
                    throw new LogicException("新旧表数据不一致，{$newColumn}字段不一致，新表：{$newData[$newColumn]}，旧表：{$oldData[$oldColumn]}");
                }
            }
            // 先检查 新旧表数据是否都一样
            $log = new InventoryLog($oldData);
            $log->save();
        }
    }
}
