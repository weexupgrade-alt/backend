<?php

namespace App\Services\Inventory\Manager;

use App\BulkWarehouseBox;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkWarehouseStorage;
use App\ModelLog;
use App\Exceptions\InventoryException;
use App\InventoryLog;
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

        $containers = collect($this->bulkWarehouseManager->changedStorages)->pluck('container')->all();
        $containerIds = collect($this->bulkWarehouseManager->changedStorages)->pluck('container_id')->all();

        $boxes = collect($this->inventoryable->delivery->boxes)->pluck('id')->all();

        $commodity = $this->inventoryable->commodity;

        foreach ($this->bulkWarehouseManager->changedCount as $changed) {
            $meta = is_array($this->meta) ? $this->meta : [$this->meta];
            $meta = array_merge([
                'commodity_id' => $commodity->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount'],
                'order_id' => $this->order->id,
                'order_no' => $this->order->orderId,
                'container_id' => $containerIds,
                'container' => $containers,
                'boxes' => $boxes
            ], $meta);
            $params = [
                'event' =>InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                'meta' => $meta,
                'warehouse_id'=> $this->order->warehouse_id,
                'change_method' => InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER,
                'add_quantity'  => $changed['type']  == InventoryLog::METHOD_PUTAWAY ? $changed['count']: 0,
                'deduce_quantity'  => $changed['type']  == InventoryLog::METHOD_OUTBOUND ? $changed['count']: 0,
                'before_quantity' => $changed['beforeCount'],
                'after_quantity' => $changed['afterCount'],
                'commodity_id' => $commodity->id,
                'commodity_name' => $commodity->declareChineseName,
                'commodity_barcode' => $commodity->barCode,
                'user_id' => $commodity->user_id,
                'order_id' => $this->order->id,
                'order_no' => $this->order->orderId,
                'order_type' => $this->order->type,
                'container_id' => implode(',', $containerIds),
                'container' => implode(',', $containers),
            ];

            $log = ModelLog::build($params);
            $commodity->logs()->save($log);
        }
    }

    public function saveInventories()
    {
        $deliveryIndex = $this->externalData;
        $commodity = $this->inventoryable->commodity;
        $warehouseId = $this->order->warehouse_id;
        $isTransport = $this->order->is_transport;

        $availableCount = $commodity->warehouseMountedCountRealTime($warehouseId);

        // 如果是三方面单，取消 sortingCount 占用
        if ($this->order->is_third()){
            $commodity->deduceSortingCount($this->inventoryChangeCount, $warehouseId);
        }else{ //如果是非三方面单，因为其并没有占用 sortingCount，为了保证 sorting_count 占用了能够出库成功，这里 availableCount 要减去 sortingCount
            $sorting_count = $commodity->sortingCountByWarehouse($warehouseId);
            $availableCount -= $sorting_count;
        }

        if ($this->inventoryChangeCount > $availableCount) {
            throw new InventoryException('发货信息' . ($deliveryIndex + 1) . '中SKU为 ' . $commodity->SKU . ' 的商品库存不足，现有 ' . $availableCount . ' 需求 ' . $this->inventoryChangeCount);
        }

        // 扣减大宗产品库存
        $box = BulkWarehouseBox::outboundBuild(
            ['commodity' => $commodity, 'count' => $this->inventoryChangeCount],
            $warehouseId,
            '',
            $isTransport
        );

        // 转运订单只能从关联的「头程箱子」对应的「储位箱子」中取货
        if ($isTransport) {
            $box->setMeta('entryBoxIds', $this->order->transportEntryBoxes());
        }

        $this->bulkWarehouseManager = new BulkWarehouseManager($box);
        $res1 = $this->bulkWarehouseManager->outbound();

        return $res1;
    }
}
