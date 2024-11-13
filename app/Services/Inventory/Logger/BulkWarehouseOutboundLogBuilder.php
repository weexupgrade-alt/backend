<?php

namespace App\Services\Inventory\Logger;

use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Helper;
use App\Services\SnowflakeService;

/**
 * @deprecated 大宗小包合并进行废弃大宗所有出入库文件。统一使用小包库日志记录类
 */
class BulkWarehouseOutboundLogBuilder extends BulkWarehouseInventoryBuilder
{
    public static self $instance;

    public function __construct()
    {
        Helper::deprecatedLog('BulkWarehouseOutboundLogBuilder');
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
        // 这里需要注意一下，入库和出库有区别，入库返回的是 BulkWarehouseStorage 集合，出库返回的是包含储位相关字段的数组
        // 获取储位 id
        $containerIds = collect($this->changedStorages)->pluck('container_id')->all();
        // 获取储位编号
        $containers = collect($this->changedStorages)->pluck('container')->all();

        $order = null;
        $boxes = [];
        if ($item = $this->getItem()) {
            $order = $item->delivery->order ?? null;
            $boxes = collect($item->delivery->boxes)->pluck('id')->all();
        }

        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->getChangedLog() as $logger) {
            $meta = $this->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];

            if ($order) {
                $meta['order_id'] = $order->id;
                $meta['order_no'] = $order->orderId;
            }

            if (count($boxes) > 0) {
                $meta['boxes'] = $boxes;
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
            $params = $logger->buildLog();

            if ($order) {
                $params = array_merge([
                    'order_id' => $order->id,
                    'order_no' => $order->orderId,
                    'order_type' => $order->order_type,
                ], $params);
            }

            $log = BulkWarehouseInventoryLog::build($params);
            if ('container' == $this->saveType) {
                $container = BulkWarehouseStorage::query()->whereIn('id', $containerIds)->first();
                $container->bulkWarehouseLogs()->save($log);
            } elseif ('commodity' == $this->saveType) {
                $commodity->warehouseLogs()->save($log);
            }
        }
    }
}
