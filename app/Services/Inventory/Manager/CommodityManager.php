<?php

namespace App\Services\Inventory\Manager;

use App\Commodity;
use App\BulkCommodity;
use App\InventoryLog;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\ModelLog;
use App\Services\Inventory\WarehouseManager;
use App\Services\Inventory\BulkWarehouseManager;

class CommodityManager extends InventoryManager
{
    private $bulkCommodity;

    // 库存变更业务: 一般产品转大宗产品
    public function __construct(Commodity $commodity)
    {
        $this->inventoryable = $commodity;
        $this->inventoryChangeCount = $commodity->transferCount;
    }

    public function setBulkCommodity(BulkCommodity $bulkCommodity)
    {
        $this->bulkCommodity = $bulkCommodity;
    }

    public function saveInventoryLog()
    {

        $containers = collect($this->bulkWarehouseManager->changedStorages)->pluck('container_id')->all();
        $containerIds = collect($this->bulkWarehouseManager->changedStorages)->pluck('id')->all();

        foreach ($this->bulkWarehouseManager->changedCount as $changed) {
            $meta = is_array($this->meta) ? $this->meta : [$this->meta];
            $meta = array_merge([
                'commodity_id' => $changed['commodity']->id,
                'from_commmodity_id' => $this->inventoryable->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount'],
                'container' => $containers,
                'container_id' => $containerIds,
            ], $meta);

            $params = [
                'event' =>InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                'meta' => $meta,
                'warehouse_id'=>$this->externalData['warehouse_id'],
                'change_method' => InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY,
                'add_quantity'  => $changed['type']  == InventoryLog::METHOD_PUTAWAY ? $changed['count']: 0,
                'deduce_quantity'  => $changed['type']  == InventoryLog::METHOD_OUTBOUND ? $changed['count']: 0,
                'before_quantity' => $changed['beforeCount'],
                'after_quantity' => $changed['afterCount'],
                'commodity_id' => $changed['commodity']->id,
                'commodity_name' => $changed['commodity']->declareChineseName,
                'commodity_barcode' => $changed['commodity']->barCode,
                'user_id' => $changed['commodity']->user_id,
                'container_id' => implode(',', $containerIds),
                'container' => implode(',', $containers),

            ];
            $log = ModelLog::build($params);
            $changed['commodity']->logs()->save($log);
        }
    }

    public function saveInventories()
    {
        // 扣减一般产品库存
        $this->warehouseManager = new WarehouseManager();
        $res1 = $this->warehouseManager->outbound(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY,
            null,
            false
        );

        // 增加大宗产品库存
        $box = BulkWarehouseBox::putAwayBuild(
            [
                'commodity' => $this->bulkCommodity,
                'count' => $this->inventoryChangeCount
            ],
            $this->externalData['warehouse_id'],
            BulkWarehouseStorage::SOURCE_FROM_COMMODITY
        );
        $box->setMeta('commodity_id', $this->bulkCommodity->id);
        $this->bulkWarehouseManager = new BulkWarehouseManager($box);
        $res2 = $this->bulkWarehouseManager->putAway();

        //记录dAONGoing
        return $res1 && $res2;
    }
}
