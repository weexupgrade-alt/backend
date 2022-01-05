<?php

namespace App\Services\Inventory\Manager;

use App\OrderItem;
use App\InventoryLog;
use App\Services\Inventory\WarehouseManager;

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
         //TODO 灰度发布 功能是否上线的开关
         $flag = true;
         if ($flag) {
            $this->warehouseManager = new WarehouseManager();
            $res1 = $this->warehouseManager->outbound(
                $commodity->id,
                $this->externalData['warehouse_id'],
                $this->inventoryChangeCount,
                InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
                $this->meta,
                false
            );
         }else {
            $this->warehouseManager = new WarehouseManager();
            $res1 = $this->warehouseManager->oldOutbound(
                $commodity->id,
                $this->externalData['warehouse_id'],
                $this->inventoryChangeCount,
                InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
                $this->meta,
                false
            );
         }


        return $res1;
    }
}
