<?php

namespace App\Services\Inventory\Logger;


use App\BulkCommodity;
use App\InventoryLog;
use App\ModelLogCopy;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\ReturnPlanErrorManager;
use App\Services\SnowflakeService;

class ReturnPlanErrorLogBuilder extends LogBuilder
{


    public ReturnPlanErrorManager $manager;

    /**
     * @param ReturnPlanErrorManager $manager
     * @return $this
     */
    public function setManager(ReturnPlanErrorManager $manager)
    {
        $this->manager = $manager;
        return $this;
    }

    public function saveLog()
    {
        /** @var  BulkWarehouseManager $warehouseManager */
        $warehouseManager = $this->manager->getBulkWarehouseManager();
        $manager = $this->manager;
        /** @var BulkCommodity $bulkCommodity */
        $bulkCommodity = $manager->getInventoryable();

        $containers = collect($warehouseManager->changedStorages)->pluck('container_id')->all();
        $containerIds = collect($warehouseManager->changedStorages)->pluck('id')->all();

        foreach ($warehouseManager->changedCount as $changed) {
            $meta = $this->manager->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];
            $meta = array_merge([
                'commodity_id' => $bulkCommodity->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount'],
                'container_id' => $containerIds,
                'container' => $containers,
            ], $meta);

            $params = [
                'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                'meta' => $meta,
                'warehouse_id' => $manager->getExternalData()['warehouse_id'],
                'change_method' => InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR,
                'add_quantity' => $manager->getInventoryChangeCount(),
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
            $bulkCommodity->logsCopy()->save($log);
        }
    }
}
