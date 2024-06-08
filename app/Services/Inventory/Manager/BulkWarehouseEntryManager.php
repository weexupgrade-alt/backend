<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkWarehouseEntryBox;
use App\InventoryLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkWarehousePutAwayLogBuilder;
use App\Warehouse;

class BulkWarehouseEntryManager extends InventoryManager
{
    // 库存变更业务: 大宗产品 头程入库
    public function __construct(BulkCommodity $commodity)
    {
        $this->inventoryable = $commodity;
        $this->loggerBuilder = new BulkWarehousePutAwayLogBuilder('commodity', InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY);
    }

    public function saveInventories()
    {
        $this->warehouseManager = new BulkWarehouseManager();
        $sourceId = isset($this->externalData['warehouse_entry_id']) ? $this->externalData['warehouse_entry_id'] : null;
        $entry = $this->externalData['entry'];

        $now = $this->externalData['now'];
        $storageBatch = $this->externalData['storageBatch'];
        // 储位类型
        $containerType = $this->externalData['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT;
        // 设置上架数量
        $this->inventoryChangeCount = $this->inventoryable->transferCount;
        // 是否卡车的参数传递过去
        $isTruck = $this->externalData['is_truck'] ?? null;
        // 是否放满参数传递
        $isFull = $this->externalData['is_full'] ?? null;
        // 是否转运参数传递
        $isTransport = $this->externalData['is_transport'] ?? null;
        // 在这一步整理转运的箱子数据，不同的上架形式转运的数据来源可能不用
        $transportBoxIds = $this->externalData['box_id'] ?? [];
        // 如果是转运 则走转运上架，如果是普通上架则走普通上架
        if (!is_null($isTransport) && $isTransport == true) {
            // 根据箱子号 去查询对应头程箱子数据
            $warehouseBox = BulkWarehouseEntryBox::query()->with(['items'])->whereIn('id', explode(',', $transportBoxIds))->get();
            // 设置 tracking
            $trackingNo = InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY . '-' . $entry->entryId;
            $this->result = $this->warehouseManager->transportPutAway(
                $warehouseBox,
                $this->externalData['warehouse_id'],
                InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY,
                $this->getMeta(),
                null,
                $sourceId,
                $this->getContainerId(),
                $this->getStorageArea(),
                $storageBatch,
                $now,
                $containerType,
                $isFull,
                $isTruck,
                $trackingNo
            );
        } else {
            // 普通上架
            $this->result = $this->warehouseManager->putAway(
                $this->inventoryable->id,
                $this->externalData['warehouse_id'],
                $this->inventoryChangeCount,
                InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY,
                $this->getMeta(),
                null,
                $sourceId,
                $this->getContainerId(),
                $this->getStorageArea(),
                $this->getMaxcount(),
                $storageBatch,
                $now,
                $containerType,
            );
        }

        return $this->result;

//        $this->bulkWarehouseManager = new BulkWarehouseManager();
//        $this->bulkWarehouseManager->setLogBuilder($this->loggerBuilder);
//        $res = $this->bulkWarehouseManager->putAway();
//        $this->result = $this->bulkWarehouseManager->changedStorages[0];
//        return $res;
    }

    public function saveInventoryLog()
    {
        /** @var BulkWarehousePutAwayLogBuilder $loggerBuilder */
        $loggerBuilder = $this->loggerBuilder;
        $loggerBuilder->setMeta(is_array($this->meta) ? $this->meta : [$this->meta]);
        $loggerBuilder->saveLog();
    }
}
