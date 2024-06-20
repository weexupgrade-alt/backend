<?php

namespace App\Services\Inventory\Manager;

use App\BulkWarehouseBox;
use App\BulkOutboundOrderDeliveryItem;
use App\Exceptions\InventoryException;
use App\InventoryLog;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkWarehouseOutboundLogBuilder;

class BulkOutboundOrderManager extends InventoryManager
{
    private $order;

    // 库存变更业务: 大宗产品 出库订单
    public function __construct(BulkOutboundOrderDeliveryItem $deliveryItem)
    {
        $this->loggerBuilder = new BulkWarehouseOutboundLogBuilder('commodity', InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER);
        $this->inventoryable = $deliveryItem;
        $this->inventoryChangeCount = $deliveryItem->count;

        $this->order = $this->inventoryable->delivery->order;
    }

    public function saveInventoryLog()
    {
        /** @var BulkWarehouseOutboundLogBuilder $loggerBuilder */
        $loggerBuilder = $this->loggerBuilder;
        $loggerBuilder->setItem($this->inventoryable);
        $loggerBuilder->saveLog();
    }

    public function saveInventories()
    {
        $deliveryIndex = $this->externalData;
        $commodity = $this->inventoryable->commodity;
        $warehouseId = $this->order->warehouse_id;
        $isTransport = $this->order->is_transport;


        if ($isTransport) { // 转运订单：校验库存是否充足
            $availableCount = $commodity->warehouseMountedCountRealTime($warehouseId);
            if ($this->inventoryChangeCount > $availableCount) {
                throw new InventoryException('发货信息' . ($deliveryIndex + 1) . '中SKU为 ' . $commodity->SKU . ' 的商品库存不足，现有 ' . $availableCount . ' 需求 ' . $this->inventoryChangeCount);
            }
        }

        // 如果是三方面单，取消 sortingCount 占用
        if ($this->order->isThird()) {
            // @whj-notice 届时 vc / transfer 的订单，也需要取消 sortingCount 占用
            $commodity->deduceSortingCount($this->inventoryChangeCount, $warehouseId);
        } elseif (!$isTransport) {
            // 如果是非三方面单 的非转运订单，要确保占用了 sortingCount 的库存能够出库，所以可用库存要减去 sortingCount
            $sorting_count = $commodity->sortingCountByWarehouse($warehouseId);
        }


        // @whj-notice 转运订单只能从关联的「头程箱子」对应的「储位箱子」中取货, 还是走老的出库逻辑； 这里应该还需要改造；
        if ($isTransport) {
            // 扣减大宗产品库存
            $box = BulkWarehouseBox::outboundBuild(
                ['commodity' => $commodity, 'count' => $this->inventoryChangeCount],
                $warehouseId,
                '',
                $isTransport
            );
            $box->setMeta('entryBoxIds', $this->order->transportEntryBoxes());
            // @whj-notice BulkWarehouseManager 已经重构，无法传递 $box ，
            $this->bulkWarehouseManager = new BulkWarehouseManager($box);
//            $this->bulkWarehouseManager->setLogBuilder($this->loggerBuilder);
            $res1 = $this->bulkWarehouseManager->outbound();
        } else { // 非转运订单，走按照下架方案出库 的逻辑
            $this->bulkWarehouseManager = new BulkWarehouseManager();
            $res1 = $this->bulkWarehouseManager->outbundByBacklog(
                $commodity->id,
                $warehouseId,
                $this->inventoryChangeCount,
                InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER,
                $this->order->id,
                WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER,
            );
        }


        return $res1;
    }

    /**
     * @return mixed
     */
    public function getOrder()
    {
        return $this->order;
    }
}
