<?php

namespace App\Services\Business\Inventory\Manager;

use App\Exceptions\InventoryException;
use App\Helper;
use App\InventoryLog;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderItem;
use App\Services\Business\Inventory\WarehouseManager;

class BulkOutboundOrderManager extends InventoryManager
{
    private $order;

    // 库存变更业务: 大宗产品 出库订单
    public function __construct(OrderItem $deliveryItem)
    {
        $this->inventoryable = $deliveryItem;
        $this->inventoryChangeCount = $deliveryItem->count;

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
            $this->bulkWarehouseManager = new WarehouseManager();
            $res1 = $this->bulkWarehouseManager->transportOutbound(
                $commodity->id,
                $warehouseId,
                $this->inventoryChangeCount,
                InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER,
                $this->order->id,
                $this->order->transportEntryBoxes(),
                "出库单单号：" . $this->order->orderId,
            );
        } else { // 非转运订单，走按照下架方案出库 的逻辑
            $this->bulkWarehouseManager = new WarehouseManager();
            $res1 = $this->bulkWarehouseManager->outbound(
                $commodity->id,
                $warehouseId,
                $this->inventoryChangeCount,
                InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER,
                $this->order->id,
                WarehouseStorageCommodityBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER,
                "出库单单号：" . $this->order->orderId,
            );
        }
        return $res1;
    }
}
