<?php

namespace App\Services\Inventory\Logger;

use App\BulkCommodity;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryItem;
use App\InventoryLog;
use App\BulkWarehouseInventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\BulkOutboundOrderManager;
use App\Services\SnowflakeService;

/**
 * 大宗出库日志
 */
class BulkOutboundOrderLogBuilder extends BulkWarehouseInventoryBuilder
{
    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER;

    protected BulkOutboundOrderDeliveryItem $item;

    /**
     * @return BulkOutboundOrderDeliveryItem
     */
    public function getItem(): BulkOutboundOrderDeliveryItem
    {
        return $this->item;
    }

    /**
     * @param BulkOutboundOrderDeliveryItem $item
     */
    public function setItem(BulkOutboundOrderDeliveryItem $item): void
    {
        $this->item = $item;
    }

    public function saveLog()
    {
        $containers = collect($this->getChangedStorages())->pluck('container')->all();
        $containerIds = collect($this->getChangedStorages())->pluck('container_id')->all();

        $boxes = collect($this->item->delivery->boxes)->pluck('id')->all();
        $order = $this->item->delivery->order;
        /** @var BulkWarehouseInventoryLogger $logger */
        foreach ($this->getChangedLog() as $logger) {
            $commodity = $logger->getBulkCommodity();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $before = $commodity->warehouseMountedCountRealTime($order->warehouse_id);
            $logger->setBeforeQuantity($before);
            $meta = [
                'commodity_id' => $commodity->id,
                'before_count' => $logger->getBeforeQuantity(),
                'after_count' => $logger->getAfterQuantity(),
                'order_id' => $order->id,
                'order_no' => $order->orderId,
                'container_id' => $containerIds,
                'container' => $containers,
                'boxes' => $boxes
            ];
            $logger->setMeta($meta);
            $logger->setContainerId(implode(',', $containerIds));
            $logger->setContainers(implode(',', $containers));
            $params = $logger->buildLog();
            $params = array_merge([
                'order_id' => $order->id,
                'order_no' => $order->orderId,
                'order_type' => $order->type,
            ], $params);

            $log = BulkWarehouseInventoryLog::build($params);
            $commodity->warehouseLogs()->save($log);
        }
    }
}
