<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\InventoryLog;
use App\ModelLog;
use App\Services\Inventory\BulkWarehouseManager;

class BulkWarehouseEntryManager extends InventoryManager
{
    // 库存变更业务: 大宗产品 头程入库
    public function __construct(BulkWarehouseBox $box)
    {
        $this->inventoryable = $box;
    }

    public function saveInventoryLog()
    {

        foreach ($this->bulkWarehouseManager->changedCount as $changed) {
            $meta = is_array($this->meta) ? $this->meta : [$this->meta];
            $meta = array_merge([
                'commodity_id' => $changed['commodity']->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount']
            ], $meta);

            $params = [
                'event' =>InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                'meta' => $meta,
                'warehouse_id'=> $changed['warehouseId'],
                'change_method' => InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY,
                'add_quantity'  => $changed['afterCount'] - $changed['beforeCount'] > 0 ?  $changed['afterCount'] - $changed['beforeCount'] : 0,
                'deduce_quantity'  => $changed['afterCount'] - $changed['beforeCount'] <  0 ?  $changed['beforeCount'] - $changed['afterCount'] : 0,
                'before_quantity' => $changed['beforeCount'],
                'after_quantity' => $changed['afterCount'],
                'commodity_id' => $changed['commodity']->id,
                'commodity_name' => $changed['commodity']->declareChineseName,
                'commodity_barcode' => $changed['commodity']->barCode,
                'user_id' => $changed['commodity']->user_id,
                "entry_no" => $meta['entry_no'],
                "entry_id" => $meta['entry_id'],

            ];
            $log = ModelLog::build($params);
            $changed['commodity']->logs()->save($log);
        }
    }

    public function saveInventories()
    {
        $this->bulkWarehouseManager = new BulkWarehouseManager($this->inventoryable);
        $res = $this->bulkWarehouseManager->putAway();
        $this->result = $this->bulkWarehouseManager->changedStorages[0];
        return $res;
    }
}
