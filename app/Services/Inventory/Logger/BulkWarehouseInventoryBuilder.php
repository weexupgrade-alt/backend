<?php

namespace App\Services\Inventory\Logger;

use App\BulkCommodity;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Exceptions\LogicException;
use App\Helper;
use App\ModelLog;
use App\Services\SnowflakeService;

class BulkWarehouseInventoryBuilder
{
    protected string $requestId;

    public $changedLog = [];

    public $changedStorages = [];

    /**
     * @var array
     * 需要检查的字段，以及新旧表的对应关系
     * 新表字段 => 旧表字段
     */
    public $checkColumnNewVsOld = [
        'event' => 'event',
        'warehouse_id' => 'warehouse_id',
        'change_method' => 'change_method',
        'add_quantity' => 'add_quantity',
        'deduce_quantity' => 'deduce_quantity',
        'before_quantity' => 'before_quantity',
        'after_quantity' => 'after_quantity',
        'commodity_id' => 'commodity_id',
        'commodity_name' => 'commodity_name',
        'commodity_barcode' => 'commodity_barcode',
        'container_id' => 'container_id',
        'container' => 'container',
        'user_id' => 'user_id',
    ];

    public array $oldLog = [];

    /**
     * @var bool 配置是否写入旧表
     */
    public bool $saveToOld = false;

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
    public function getOldLog(): array
    {
        return $this->oldLog;
    }

    /**
     * @param  array $oldLog
     * @return void
     */
    public function setOldLog(array $oldLog): void
    {
        $this->oldLog[] = $oldLog;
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

    public function checkAndSaveOld(BulkWarehouseInventoryLog $new, array $old, BulkCommodity|BulkWarehouseStorage $logable)
    {
        if (!$this->saveToOld) {
            return;
        }
        foreach ($this->checkColumnNewVsOld as $column) {
            Helper::writeLog('warehouses-new-old-log-check', 'new:' . json_encode($new->getAttributes()) . 'old:' . json_encode($old));
            if (isset($new->{$column}) && $new->{$column} != $old[$column]) {
                throw new LogicException('旧表和新表的数据不一致');
            }
        }
        $logable->logs()->save(
            ModelLog::build($old)
        );
    }
}
