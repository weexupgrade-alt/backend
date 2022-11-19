<?php

namespace App\Services\Inventory\Logger;


use App\BulkCommodity;
use App\Commodity;
use App\InventoryLog;
use App\ModelLogCopy;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\CommodityManager;
use App\Services\SnowflakeService;

class CommodityLogBuilder extends LogBuilder
{


    public CommodityManager $manager;

    /**
     * @param CommodityManager $manager
     * @return $this
     */
    public function setManager(CommodityManager $manager)
    {
        $this->manager = $manager;
        return $this;
    }

    public function saveLog()
    {
        /** @var  BulkWarehouseManager $warehouseManager */
        $warehouseManager = $this->manager->getBulkWarehouseManager();
        $containers = collect($warehouseManager->changedStorages)->pluck('container_id')->all();
        $containerIds = collect($warehouseManager->changedStorages)->pluck('id')->all();

        $manager = $this->manager;
        /** @var Commodity $commodity */
        $commodity = $manager->getInventoryable();
        foreach ($warehouseManager->changedCount as $changed) {
            $meta = $this->manager->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];
            /** @var BulkCommodity $bulkCommodity */
            $bulkCommodity = $changed['commodity'];
            $meta = array_merge([
                'commodity_id' => $bulkCommodity->id,
                'from_commmodity_id' => $commodity->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount'],
                'container' => $containers,
                'container_id' => $containerIds,
            ], $meta);

            $params = [
                'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                'meta' => $meta,
                'warehouse_id' => $manager->getExternalData()['warehouse_id'],
                'change_method' => InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY,
                'add_quantity' => $changed['type'] == InventoryLog::METHOD_PUTAWAY ? $changed['count'] : 0,
                'deduce_quantity' => $changed['type'] == InventoryLog::METHOD_OUTBOUND ? $changed['count'] : 0,
                'before_quantity' => $changed['beforeCount'],
                'after_quantity' => $changed['afterCount'],
                'commodity_id' => $bulkCommodity->id,
                'commodity_name' => $bulkCommodity->declareChineseName,
                'commodity_barcode' => $bulkCommodity->barCode,
                'user_id' => $bulkCommodity->user_id,
                'container_id' => implode(',', $containerIds),
                'container' => implode(',', $containers),
                'request_id' => SnowflakeService::getInstance()->getRequestId()
            ];
            $log = ModelLogCopy::build($params);
            $bulkCommodity->logs()->save($log);
        }
    }
}
