<?php

namespace App\Services\Inventory\Logger;

use App\BulkCommodity;
use App\Commodity;
use App\InventoryLog;
use App\BulkWarehouseInventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\CommodityManager;
use App\Services\SnowflakeService;

/**
 * 一般产品转大宗产品日志
 */
class CommodityLogBuilder extends BulkWarehouseInventoryBuilder
{
    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY;

    protected Commodity $commodity;

    /**
     * @return Commodity
     */
    public function getCommodity(): Commodity
    {
        return $this->commodity;
    }

    /**
     * @param Commodity $commodity
     */
    public function setCommodity(Commodity $commodity): void
    {
        $this->commodity = $commodity;
    }


    public function saveLog()
    {
        $containerIds = collect($this->changedStorages)->pluck('id')->all();
        $containers = collect($this->changedStorages)->pluck('container_id')->all();

        $commodity = $this->getCommodity();
        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->changedLog as $key => $logger) {
            $bulkCommodity = $logger->getBulkCommodity();

            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $meta = [
                'commodity_id' => $bulkCommodity->id,
                'from_commodity_id' => $commodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'container_id' => $containerIds,
                'container' => $containers
            ];
            $logger->setMeta($meta);
            $logger->setContainerId(implode(',', $containerIds));
            $logger->setContainers(implode(',', $containers));
            $params = $logger->buildLog();

            $log = BulkWarehouseInventoryLog::build($params);
            $bulkCommodity->logs()->save($log);

            $this->checkAndSaveOld($log, $this->oldLog[$key], $bulkCommodity);
        }
    }
}
