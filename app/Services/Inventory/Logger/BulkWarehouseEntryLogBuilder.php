<?php

namespace App\Services\Inventory\Logger;


use App\Commodity;
use App\InventoryLog;
use App\ModelLogCopy;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\BulkOutboundOrderManager;
use App\Services\SnowflakeService;

class BulkWarehouseEntryLogBuilder extends LogBuilder
{


    public BulkOutboundOrderManager $manager;

    /**
     * @param BulkOutboundOrderManager $manager
     * @return $this
     */
    public function setManager(BulkOutboundOrderManager $manager)
    {
        $this->manager = $manager;
        return $this;
    }

    public function saveLog()
    {
        /** @var  BulkWarehouseManager $warehouseManager */
        $warehouseManager = $this->manager->getBulkWarehouseManager();
        $containers = collect($warehouseManager->changedStorages)->pluck('container')->all();
        $containerIds = collect($warehouseManager->changedStorages)->pluck('container_id')->all();
        foreach ($warehouseManager->changedCount as $changed) {
            $meta = $this->manager->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];
            /** @var Commodity $commodity */
            $commodity = $changed['commodity'];
            $meta = array_merge([
                'commodity_id' => $commodity->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount'],
                'container' => $containers,
                'container_id' => $containerIds
            ], $meta);

            $params = [
                'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                'meta' => $meta,
                'warehouse_id' => $changed['warehouseId'],
                'change_method' => InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY,
                'add_quantity' => $changed['type'] == InventoryLog::METHOD_PUTAWAY ? $changed['count'] : 0,
                'deduce_quantity' => $changed['type'] == InventoryLog::METHOD_OUTBOUND ? $changed['count'] : 0,
                'before_quantity' => $changed['beforeCount'],
                'after_quantity' => $changed['afterCount'],
                'commodity_id' => $commodity->id,
                'commodity_name' => $commodity->declareChineseName,
                'commodity_barcode' => $commodity->barCode,
                'user_id' => $commodity->user_id,
                "entry_no" => $meta['entry_no'],
                "entry_id" => $meta['entry_id'],
                'container_id' => implode(',', $containerIds),
                'container' => implode(',', $containers),
                'request_id' => SnowflakeService::getInstance()->getRequestId(),
            ];
            $log = ModelLogCopy::build($params);
            $commodity->logsCopy()->save($log);
        }
    }
}
