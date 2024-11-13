<?php

namespace App\Services\Inventory\Logger;

use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Helper;
use App\Services\SnowflakeService;

/**
 * @deprecated 大宗小包合并进行废弃大宗所有出入库文件。统一使用小包库日志记录类
 */
class BulkWarehousePutAwayLogBuilder extends BulkWarehouseInventoryBuilder
{
    public static self $instance;

    public function __construct()
    {
        Helper::deprecatedLog('BulkWarehousePutAwayLogBuilder');
    }

    public static function getInstance()
    {
        // note: 在通过脚本跑任务，单例模式下，写入多个出入库日志时，会导致一些数据叠加。
        // 所以脚本运行时不用单例
        if (empty(self::$instance) || app()->runningInConsole()) {
            self::$instance = new (get_called_class());
//            self::$instance->logModel = new (self::$instance->getTableName());
        }
        return self::$instance;
    }

    /**
     * 之前大宗出入库日志和小包差异过大， 重写大宗这块日志，
     * 这里暂时留了一个简化版， 后续这里可能还要优化
     * 这里一定要重点测试，极大可能存在问题
     * @return void
     */
    public function newSaveLog()
    {
        $logData = $this->buildLog();
        $logData['request_id'] = SnowflakeService::getInstance()->getRequestId();
        $logModel = BulkWarehouseInventoryLog::build($logData);
        $logModel->save();
//        $this->checkAndSaveOld();
//        $this->clearLogData();
    }

    public function saveLog()
    {
        $boxIds = collect($this->changedStorages)->pluck('boxId')->all();
        $itemIds = collect($this->changedStorages)->pluck('itemId')->all();
        $containerIds = collect($this->changedStorages)->pluck('id')->all();
        $containers = collect($this->changedStorages)->pluck('container_id')->all();

        $commodity = $this->getCommodity();
        $bulkWarehouseBox = $this->getBox();

        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->getChangedLog() as $logger) {
            $meta = $this->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];

            // 如果有小包商品则追加来源商品日志
            if ($commodity) {
                $meta['from_commodity_id'] = $commodity->id;
            }

            if ($bulkWarehouseBox) {
                $meta['box'] = $bulkWarehouseBox->trackingNumber();
                $meta['user_id'] = $bulkWarehouseBox->userId();
                $meta['type'] = $bulkWarehouseBox->storageType();
            }

            if (!empty($boxIds)) {
                $meta['boxIds'] = implode(',', $boxIds);
            }

            if (!empty($itemIds)) {
                $meta['itemIds'] = implode(',', $itemIds);
            }

            $commodity = $logger->getBulkCommodity();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $meta = array_merge([
                'commodity_id' => $commodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'container_id' => $containerIds,
                'container' => $containers,
                'change-type' => $this->changeType,
            ], $meta);
            $logger->setMeta($meta);
            $logger->setContainerId(implode(',', $containerIds));
            $logger->setContainers(implode(',', $containers));

            if (isset($meta['entry_id'])) {
                $logger->setEntryId($meta['entry_id']);
            }

            if (isset($meta['entry_no'])) {
                $logger->setEntryNo($meta['entry_no']);
            }

            $log = BulkWarehouseInventoryLog::build($logger->buildLog());
            if ('container' == $this->saveType) {
                $container = BulkWarehouseStorage::query()->whereIn('id', $containerIds)->first();
                $container->bulkWarehouseLogs()->save($log);
            } elseif ('commodity' == $this->saveType) {
                $commodity->warehouseLogs()->save($log);
            }
        }
    }
}
