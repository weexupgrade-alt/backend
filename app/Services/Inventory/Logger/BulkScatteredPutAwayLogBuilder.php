<?php

namespace App\Services\Inventory\Logger;

use App\InventoryLog;
use App\BulkWarehouseInventoryLog;
use Illuminate\Database\Eloquent\InvalidCastException;
use Illuminate\Database\Eloquent\JsonEncodingException;

/**
 * 大宗零星上架日志
 */
class BulkScatteredPutAwayLogBuilder extends BulkWarehouseInventoryBuilder
{
    protected $event = InventoryLog::EVENT_BULK_SCATTERED_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY;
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

    public function setEvent($event)
    {
        $this->event = $event;
    }

    /**
     * saveLog
     * @return void
     * @throws InvalidCastException
     * @throws JsonEncodingException
     */
    public function saveLog()
    {
        $containerIds = collect($this->changedStorages)->pluck('id')->all();
        $containers = collect($this->changedStorages)->pluck('container_id')->all();
        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->getChangedLog() as $logger) {
            $meta = $this->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];
            $commodity = $logger->getBulkCommodity();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $meta = array_merge([
                'commodity_id' => $commodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'container_id' => $containerIds,
                'container' => $containers
            ], $meta);
            $logger->setMeta($meta);
            $logger->setContainerId(implode(',', $containerIds));
            $logger->setContainers(implode(',', $containers));
            $params = $logger->buildLog();

            $log = BulkWarehouseInventoryLog::build($params);
            $commodity->warehouseLogs()->save($log);
        }
    }
}
