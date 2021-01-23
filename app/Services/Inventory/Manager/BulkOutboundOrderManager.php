<?php

namespace App\Services\Inventory\Manager;

use App\BulkWarehouseBox;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkWarehouseStorage;
use App\ModelLog;
use App\Exceptions\InventoryException;
use App\Services\Inventory\BulkWarehouseManager;

class BulkOutboundOrderManager extends InventoryManager
{
    private $order;

    // 库存变更业务: 大宗产品 出库订单
    public function __construct(BulkOutboundOrderDeliveryItem $deliveryItem)
    {
        $this->inventoryable = $deliveryItem;
        $this->inventoryChangeCount = $deliveryItem->count;

        $this->order = $this->inventoryable->delivery->order;
    }

    public function saveInventoryLog()
    {
        foreach ($this->bulkWarehouseManager->changedCount as $changed) {
            $meta = is_array($this->meta) ? $this->meta : [$this->meta];
            $log = ModelLog::build('bulk-commodity-storage-change', array_merge([
                'commodity_id' => $this->inventoryable->commodity->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount']
            ], $meta), $this->order->warehouse_id);
            $this->inventoryable->commodity->logs()->save($log);
        }
    }

    public function saveInventories()
    {
        $deliveryIndex = $this->externalData;
        $commodity = $this->inventoryable->commodity;
        $warehouseId = $this->order->warehouse_id;
        $isTransport = $this->order->is_transport;

        $storageCount = $commodity->storageCountByWarehouseId($warehouseId);
        if ($this->inventoryChangeCount > $storageCount) {
            throw new InventoryException('发货信息' . ($deliveryIndex + 1) . '中SKU为 ' . $commodity->SKU . ' 的商品库存不足，现有 ' . $storageCount . ' 需求 ' . $this->inventoryChangeCount);
        }

        // 扣减大宗产品库存
        $box = BulkWarehouseBox::outboundBuild(
            [
                'commodity' => $commodity,
                'count' => $this->inventoryChangeCount
            ],
            $warehouseId,
            '',
            $isTransport
        );

        if ($isTransport) {
            $box->setMeta('entryBoxIds', $this->order->transportEntryBoxes());
        }

        $this->bulkWarehouseManager = new BulkWarehouseManager($box);
        $res1 = $this->bulkWarehouseManager->outbound();

        return $res1;
    }
}
