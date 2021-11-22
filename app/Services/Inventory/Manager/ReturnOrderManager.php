<?php

namespace App\Services\Inventory\Manager;

use App\Commodity;
use App\InventoryLog;
use App\ReturnOrder;
use App\Services\Inventory\WarehouseManager;

class ReturnOrderManager extends InventoryManager
{
    // 库存变更业务: 一般产品 退件认领
    public function __construct(Commodity $commidity)
    {
        $this->inventoryable        = $commidity;
        $this->inventoryChangeCount = $commidity->transferCount;
    }

    public function saveInventories()
    {
        $this->warehouseManager = new WarehouseManager();

        $remark     = null;
        $forceStack = false;
        // ali退件订单，强制上架密集区
        if (isset($this->externalData['order'])) {
            $order = $this->externalData['order'];
            $remark = $order->orderId;
            if ($order->source == ReturnOrder::SOURCE_ALI) {
                $forceStack = true;
            }
        }

        $this->result = $this->warehouseManager->putAway(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            InventoryLog::CHANGE_METHOD_RETURN_ORDER,
            $remark,
            $forceStack
        );

        return $this->result;
    }
}
