<?php

namespace App\Services\Inventory\Logger;


use App\BulkCommodity;
use App\BulkOutboundOrderDeliveryItem;
use App\InventoryLog;
use App\BulkWarehouseInventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\BulkOutboundOrderManager;
use App\Services\SnowflakeService;

/**
 * 大宗出库日志
 */
class BulkOutboundOrderLogBuilder extends LogBuilder
{

    protected $event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;

    protected $method = InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER;

    public BulkOutboundOrderManager $manager;

    /**
     * @param BulkOutboundOrderManager $manager
     * @return $this
     */
    public function setManager(BulkOutboundOrderManager $manager)
    {
        $this->manager = $manager;
        return $this;
    }

    public function saveLog()
    {
        /** @var BulkWarehouseManager $warehouseManager */
        $warehouseManager = $this->manager->getBulkWarehouseManager();
        $containers = collect($warehouseManager->changedStorages)->pluck('container')->all();
        $containerIds = collect($warehouseManager->changedStorages)->pluck('container_id')->all();
        $manager = $this->manager;
        $order = $manager->getOrder();
        /** @var BulkOutboundOrderDeliveryItem $item */
        $item = $manager->getInventoryable();

        /** @var BulkCommodity $commodity */
        $commodity = $item->commodity;

        $boxes = collect($item->delivery->boxes)->pluck('id')->all();
        foreach ($warehouseManager->changedCount as $changed) {
            $meta = $this->manager->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];

            $logger = new BulkWarehouseInventoryLogger();
            $logger->setEvent($this->event);
            $logger->setChangeMethod($this->method);
            $logger->setBeforeQuantity($changed['beforeCount']);
            $changed['type'] == InventoryLog::METHOD_PUTAWAY && $logger->setAddQuantity($changed['count']);
            $changed['type'] == InventoryLog::METHOD_OUTBOUND && $logger->setDeduceQuantity($changed['count']);
            $meta = array_merge([
                'commodity_id' => $commodity->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount'],
                'order_id' => $order->id,
                'order_no' => $order->orderId,
                'container_id' => $containerIds,
                'container' => $containers,
                'boxes' => $boxes
            ], $meta);
            $logger->setMeta($meta);
            $logger->setWarehouseId($manager->getOrder()->warehouse_id);
            $logger->setBulkCommodity($commodity);
            $logger->setContainerId(implode(',', $containerIds));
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
