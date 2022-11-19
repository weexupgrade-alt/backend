<?php

namespace App\Services\Inventory\Logger;


use App\BulkOutboundOrderDeliveryItem;
use App\InventoryLog;
use App\ModelLogCopy;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Manager\BulkOutboundOrderManager;
use App\Services\SnowflakeService;

class BulkOutboundOrderLogBuilder  extends LogBuilder
{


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
        $boxes = collect($item->delivery->boxes)->pluck('id')->all();
        foreach ($warehouseManager->changedCount as $changed) {
            $meta = $this->manager->getMeta();
            $meta = is_array($meta) ? $meta : [$meta];
            $meta = array_merge([
                'commodity_id' => $item->commodity->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount'],
                'order_id' => $order->id,
                'order_no' => $order->orderId,
                'container_id' => $containerIds,
                'container' => $containers,
                'boxes' => $boxes
            ], $meta);
            $commodity = $item->commodity;
            $params = [
                'event' =>InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                'meta' => $meta,
                'warehouse_id'=> $order->warehouse_id,
                'change_method' => InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER,
                'add_quantity'  => $changed['type']  == InventoryLog::METHOD_PUTAWAY ? $changed['count']: 0,
                'deduce_quantity'  => $changed['type']  == InventoryLog::METHOD_OUTBOUND ? $changed['count']: 0,
                'before_quantity' => $changed['beforeCount'],
                'after_quantity' => $changed['afterCount'],
                'commodity_id' => $commodity->commodity->id,
                'commodity_name' => $commodity->commodity->declareChineseName,
                'commodity_barcode' => $commodity->commodity->barCode,
                'user_id' => $commodity->commodity->user_id,
                'order_id' => $order->id,
                'order_no' => $order->orderId,
                'order_type' => $order->type,
                'container_id' => implode(',', $containerIds),
                'container' => implode(',', $containers),
                'request_id' => SnowflakeService::getInstance()->getRequestId(),
            ];

            $log = ModelLogCopy::build($params);
            $commodity->commodity->logsCopy()->save($log);
        }
    }
}
