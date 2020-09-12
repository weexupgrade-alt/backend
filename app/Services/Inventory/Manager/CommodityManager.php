<?php

namespace App\Services\Inventory\Manager;

use App\Commodity;
use App\BulkCommodity;
use App\InventoryLog;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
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

        return $res1 && $res2;
    }
}
