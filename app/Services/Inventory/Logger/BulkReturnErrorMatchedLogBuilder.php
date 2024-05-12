<?php

namespace App\Services\Inventory\Logger;

use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\BulkWarehouseInventoryLog;

/**
 * 大宗异常货物认领日志
 */
class BulkReturnErrorMatchedLogBuilder extends BulkWarehouseInventoryBuilder
{
    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED;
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
        $containerIds = collect($this->changedStorages)->pluck('id')->all();
        $containers = collect($this->changedStorages)->pluck('container_id')->all();

        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->getChangedLog() as $logger) {
            try {
                $commodity = $logger->getBulkCommodity();
                $logger->setEvent($this->event);
                $logger->setChangeMethod($this->method);

                $meta = [
                    'commodity_id' => $commodity->id,
                    'before_count' => $logger->getBeforeQuantity(),
                    'after_count' => $logger->getAfterQuantity(),
                    'container_id' => implode(',', $containerIds),
                    'change-type' => 'discard',
                ];
                $meta = array_merge($meta, $this->getMeta());
                $logger->setMeta($meta);
                $logger->setContainerId(implode(',', $containerIds));
                $logger->setContainers(implode(',', $containers));
                $log = BulkWarehouseInventoryLog::build($logger->buildLog());
                $container = BulkWarehouseStorage::find($logger->getContainerId());
                $container->bulkWarehouseLogs()->save($log);
            } catch (\Throwable $th) {
                dd($th->getMessage());
            }
        }
    }
}
