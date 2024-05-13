<?php

namespace App\Services\Inventory\Logger;

use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\BulkWarehouseInventoryLog;

/**
 * 退仓入库删除日志
 */
class BulkReturnPlanDeleteBuilder extends BulkWarehouseInventoryBuilder
{
    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE;
    protected $meta;

    /**
     * getMeta
     * @return mixed
     */
    public function getMeta()
    {
        return $this->meta;
    }

    /**
     * setMeta
     * @param mixed $meta
     * @return void
     */
    public function setMeta($meta): void
    {
        $this->meta = $meta;
    }

    public function saveLog()
    {
        $boxIds = collect($this->changedStorages)->pluck('boxId')->all();
        $itemIds = collect($this->changedStorages)->pluck('itemId')->all();
        $containers = collect($this->changedStorages)->pluck('container_id')->all();
        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->getChangedLog() as $logger) {
            $commodity = $logger->getBulkCommodity();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $meta = [
                'change-type' => 'delete-plan',
                'container_id' => implode(',', $containers),
                'commodity_id' => $commodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'boxIds' => implode(',', $boxIds),
                'itemIds' => implode(',', $itemIds),
            ];
            $logger->setMeta($meta);
            $logger->setContainerId(implode(',', $containers));
            $logger->setContainers(implode(',', $containers));
            $log = BulkWarehouseInventoryLog::build($logger->buildLog());
            $container = BulkWarehouseStorage::find($logger->getContainerId());
            $container->bulkWarehouseLogs()->save($log);
        }
    }
}
