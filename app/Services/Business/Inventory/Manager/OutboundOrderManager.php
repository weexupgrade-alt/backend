<?php

namespace App\Services\Business\Inventory\Manager;

use App\InventoryLog;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderItem;
use App\Services\Business\Inventory\WarehouseManager;

class OutboundOrderManager extends InventoryManager
{
    // 库存变更业务: 一般产品 出库订单
    public function __construct(OrderItem $item)
    {
        $this->inventoryable = $item;
        $this->inventoryChangeCount = $item->count;
    }

    public function saveInventories()
    {
        // 取消SortingCount占用
        $commodity = $this->inventoryable->commodity;
        $order = $this->inventoryable->orderable;
        $commodity->deduceSortingCount($this->inventoryChangeCount, $order->warehouse_id);

        // 扣减一般产品库存
        $this->warehouseManager = new WarehouseManager();
        $this->warehouseManager->outbound(
            $commodity->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            $order->id,
            WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            $this->getMeta(),
        );
    }
}
