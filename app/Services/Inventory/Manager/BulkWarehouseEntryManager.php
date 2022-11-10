<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\Helper;
use App\InventoryLog;
use App\ModelLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkCommodityLogBuilder;

class BulkWarehouseEntryManager extends InventoryManager
{
    // 库存变更业务: 大宗产品 头程入库
    public function __construct(BulkWarehouseBox $box)
    {
        $this->inventoryable = $box;
    }

    public function saveInventoryLog()
    {

        $containers = collect($this->bulkWarehouseManager->changedStorages)->pluck('container_id')->all();
        $containerIds = collect($this->bulkWarehouseManager->changedStorages)->pluck('id')->all();

        /** @var BulkCommodityLogBuilder $item */
        foreach ($this->bulkWarehouseManager->logBuilders as $item) {
            $meta = is_array($this->meta) ? $this->meta : [$this->meta];
            $meta = array_merge([
                'commodity_id' => $item->getBulkCommodity()->id,
                'before_count' => $item->getBeforeQuantity(),
                'after_count' => $item->getBeforeQuantity() + $item->getAddQuantity() - $item->getDeduceQuantity(),
                'container' => $containers,
                'container_id' => $containerIds
            ], $meta);
            $item->setMeta($meta);
            $item->setEvent(InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE);
            $item->setChangeMethod(InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY);
            $item->setContainerId(implode(',', $containerIds));
            $item->setContainers(implode(',', $containers));
            $item->setEntryId($meta['entry_id']);
            $item->setEntryNo($meta['entry_no']);
            $item->saveLog();
        }

        /*foreach ($this->bulkWarehouseManager->changedCount as $changed) {
            $meta = is_array($this->meta) ? $this->meta : [$this->meta];
            $meta = array_merge([
                'commodity_id' => $changed['commodity']->id,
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
                'commodity_id' => $changed['commodity']->id,
                'commodity_name' => $changed['commodity']->declareChineseName,
                'commodity_barcode' => $changed['commodity']->barCode,
                'user_id' => $changed['commodity']->user_id,
                "entry_no" => $meta['entry_no'],
                "entry_id" => $meta['entry_id'],
                'container_id' => implode(',', $containerIds),
                'container' => implode(',', $containers),

            ];
            $log = ModelLog::build($params);
            $changed['commodity']->logs()->save($log);
        }*/
    }

    public function saveInventories()
    {
        $this->bulkWarehouseManager = new BulkWarehouseManager($this->inventoryable);
        $res = $this->bulkWarehouseManager->putAway();
        $this->result = $this->bulkWarehouseManager->changedStorages[0];
        return $res;
    }
}
