<?php

namespace App\Services\Business\Inventory\Manager;

use App\Exceptions\InventoryException;
use App\Helper;
use App\InventoryLog;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderItem;
use App\Services\Business\Inventory\WarehouseManager;


/**
 * 订单出库
 */
class OutboundOrderManager extends InventoryManager
{
    private $order;

    public function __construct(OrderItem $item)
    {
        $this->inventoryable = $item;
        $this->inventoryChangeCount = $item->count;

        $this->order = $this->inventoryable->orderable;
    }

    public function saveInventories()
    {
        $commodity = $this->inventoryable->commodity;
        $warehouseId = $this->order->warehouse_id;
        $isTransport = $this->order->is_transport;

        if ($isTransport) { // 转运订单：校验库存是否充足
            $availableCount = $commodity->warehouseMountedCountRealTime($warehouseId);
            if ($this->inventoryChangeCount > $availableCount) {
                throw new InventoryException(Helper::trans('bulk-outbound-order.save-inventories.insufficient-stock', [
                    'sku' => $commodity->SKU,
                    'available' => $availableCount,
                    'demand' => $this->inventoryChangeCount
                ]));
            }
        }

        // 如果是非转运订单，需要取消 sortingCount 占用
        if (!$isTransport) {
            $commodity->deduceSortingCount($this->inventoryChangeCount, $warehouseId);
        }

        if ($isTransport) {
            // 转运订单出库
            $this->warehouseManager = new WarehouseManager();
            $res1 = $this->warehouseManager->transportOutbound(
                $commodity->id,
                $warehouseId,
                $this->inventoryChangeCount,
                InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
                $this->order->id,
                $this->order->transportEntryBoxes(),
                $this->order->orderId,
            );
        } else { // 非转运订单，走按照下架方案出库 的逻辑
            $this->warehouseManager = new WarehouseManager();
            $res1 = $this->warehouseManager->outbound(
                $commodity->id,
                $warehouseId,
                $this->inventoryChangeCount,
                InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
                $this->order->id,
                WarehouseStorageCommodityBacklog::SOURCE_ORDER,
                $this->order->orderId,
            );
        }
        return $res1;
    }
}
