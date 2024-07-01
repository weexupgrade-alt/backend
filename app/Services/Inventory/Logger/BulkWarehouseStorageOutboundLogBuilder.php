<?php

namespace App\Services\Inventory\Logger;

use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\BulkWarehouseInventoryLog;
use App\Services\Inventory\Manager\BulkWarehouseEntryManager;

/**
 * 大宗库存日志
 * @deprecated 为 大宗的储位级别的出入库记录，已经在储位3.0中废弃了，不再写入
 */
class BulkWarehouseStorageOutboundLogBuilder extends LogBuilder
{
    protected $event = InventoryLog::EVENT_BULK_STORAGE_CHANGE;

    protected $method = InventoryLog::METHOD_OUTBOUND;

    protected $remainNeedCount;

    protected $warehouseId;

    /**
     * @return mixed
     */
    public function getRemainNeedCount()
    {
        return $this->remainNeedCount;
    }

    /**
     * @param mixed $remainNeedCount
     */
    public function setRemainNeedCount($remainNeedCount): void
    {
        $this->remainNeedCount = $remainNeedCount;
    }

    /**
     * @return mixed
     */
    public function getWarehouseId()
    {
        return $this->warehouseId;
    }

    /**
     * @param mixed $warehouseId
     */
    public function setWarehouseId($warehouseId): void
    {
        $this->warehouseId = $warehouseId;
    }


    public function saveLog(BulkStorageBoxItem $item)
    {
        $box = $item->box;

        /** @var BulkWarehouseStorage $container */
        $container = BulkWarehouseStorage::find($box->container_id); // 储位表主键

        $logger = new BulkWarehouseInventoryLogger();
        $logger->setWarehouseId($this->getWarehouseId());
        $logger->setEvent($this->event);
        $logger->setChangeMethod($this->method);
        $logger->setBulkCommodity($item->commodity);
        $logger->setContainers($container->container_id);
        $logger->setContainerId($container->id);
        $logger->setBeforeQuantity($item->mounted_count);
        $logger->setDeduceQuantity($this->getRemainNeedCount());
        $meta = [
            'change-type' => $this->method,
            'container_id' => $box->container_id,
            'box_id' => $box->id,
            'box_item_id' => $item->id,
            'commodity_id' => $item->commodity_id,
            'count' => $this->getRemainNeedCount(),
        ];
        if ($item->mounted_count < $this->getRemainNeedCount()) {
            $this->setRemainNeedCount($item->mounted_count);
            $logger->setDeduceQuantity($this->getRemainNeedCount());
            $meta['count'] = $item->mounted_count;
        }

        $logger->setMeta($meta);

        $log = BulkWarehouseInventoryLog::build($logger->buildLog());
        $container->bulkWarehouseLogs()->save($log);
    }
}
