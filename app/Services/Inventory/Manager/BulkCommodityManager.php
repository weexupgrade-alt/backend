<?php

namespace App\Services\Inventory\Manager;

use App\Commodity;
use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\ModelLog;
use App\InventoryLog;
use App\MessageHelper;
use App\Services\Inventory\WarehouseManager;
use App\Services\Inventory\BulkWarehouseManager;

class BulkCommodityManager extends InventoryManager
{
    private $commodity;

    // 库存变更业务: 大宗产品转一般产品
    public function __construct(BulkCommodity $bulkCommodity)
    {
        $this->inventoryable = $bulkCommodity;
        $this->inventoryChangeCount = $bulkCommodity->transferCount;
    }

    public function setCommodity(Commodity $commodity)
    {
        $this->commodity = $commodity;
    }

    public function saveInventoryLog()
    {

        foreach ($this->bulkWarehouseManager->changedCount as $changed) {
            $meta = is_array($this->meta) ? $this->meta : [$this->meta];
            $meta = array_merge([
                'commodity_id' => $this->inventoryable->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount']
            ], $meta);
            $params = [
                'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                'meta' => $meta,
                'warehouse_id'=> $this->externalData['warehouse_id'],
                'change_method' => InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY,
                'add_quantity'  => $changed['afterCount'] - $changed['beforeCount'] > 0 ?  $changed['afterCount'] - $changed['beforeCount'] : 0,
                'deduce_quantity'  => $changed['afterCount'] - $changed['beforeCount'] <  0 ?  $changed['beforeCount'] - $changed['afterCount'] : 0,
                'before_quantity' => $changed['beforeCount'],
                'after_quantity' => $changed['afterCount'],
                'commodity_id' => $this->commodity->id,
                'commodity_name' => $this->commodity->declareChineseName,
                'commodity_barcode' => $this->commodity->barCode,
                'user_id' =>  $this->commodity->user_id,

            ];

            $log = ModelLog::build($params);
            $this->inventoryable->logs()->save($log);
        }
    }

    public function saveInventories()
    {
        // 扣减大宗产品库存
        $box = BulkWarehouseBox::outboundBuild([
            'commodity' => $this->inventoryable,
            'count' => $this->inventoryChangeCount
        ], $this->externalData['warehouse_id']);
        $this->bulkWarehouseManager = new BulkWarehouseManager($box);
        $res1 = $this->bulkWarehouseManager->outbound();

        // 增加一般产品库存
        $this->warehouseManager = new WarehouseManager();
        $res2 = $this->warehouseManager->putAway(
            $this->commodity->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY
        );

        return $res1 && $res2;
    }

    public function doInventorySuccess()
    {
        $bulkCommodity = $this->inventoryable;
        MessageHelper::notifyBulkCommodityToCommon(
            $bulkCommodity->user_id,
            $bulkCommodity->SKU,
            $bulkCommodity->barCode,
            $this->commodity->barCode,
            $this->inventoryChangeCount,
            $this->commodity->rackContainerId(),
            $this->bulkWarehouseManager->changedStorages
        );
    }
}
