<?php

namespace App\Services\Inventory\Logger;

use App\Commodity;
use App\InventoryLog;
use App\ModelLogCopy;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\BulkCommodityManager;

class BulkCommodityLogBuilder extends LogBuilder
{


    public BulkCommodityManager $manager;

    protected $modelLoggers = [];

    /**
     * @param BulkCommodityManager $manager
     * @return $this
     */
    public function setManager(BulkCommodityManager $manager)
    {
        $this->manager = $manager;
        return $this;
    }

    public function setLogger(ModelLogger $modelLogger)
    {
        $this->modelLoggers[] = $modelLogger;
    }

    public function saveLog()
    {
        /** @var BulkWarehouseManager $warehouseManager */
        $warehouseManager = $this->manager->getBulkWarehouseManager();
        $containers = collect($warehouseManager->changedStorages)->pluck('container')->all();
        $containerIds = collect($warehouseManager->changedStorages)->pluck('container_id')->all();
        $manager = $this->manager;
        foreach ($warehouseManager->changedCount as $changed) {
            $meta = $this->manager->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];
            /** @var Commodity $commodity */
            $commodity = $manager->getInventoryable();
            $meta = array_merge([
                'commodity_id' => $commodity->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount'],
                'container_id' => $containerIds,
                'container' => $containers,
            ], $meta);

            $params = [
                'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                'meta' => $meta,
                'warehouse_id' => $manager->getExternalData()['warehouse_id'],
                'change_method' => InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY,
                'add_quantity' => $changed['type'] == InventoryLog::METHOD_PUTAWAY ? $changed['count'] : 0,
                'deduce_quantity' => $changed['type'] == InventoryLog::METHOD_OUTBOUND ? $changed['count'] : 0,
                'before_quantity' => $changed['beforeCount'],
                'after_quantity' => $changed['afterCount'],
                'commodity_id' => $commodity->id,
                'commodity_name' => $commodity->declareChineseName,
                'commodity_barcode' => $commodity->barCode,
                'user_id' => $commodity->user_id,
                'container_id' => implode(',', $containerIds),
                'container' => implode(',', $containers),
                'request_id' => $this->requestId,
            ];
            $log = ModelLogCopy::build($params);
            $commodity->logsCopy()->save($log);
        }
    }
}
