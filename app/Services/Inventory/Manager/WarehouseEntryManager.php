<?php

namespace App\Services\Inventory\Manager;

use App\Commodity;
use App\Exceptions\LogicException;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntry;
use App\WarehouseEntryBoxItem;
use App\InventoryLog;
use App\Services\Inventory\WarehouseManager;

class WarehouseEntryManager extends InventoryManager
{
    // 库存变更业务: 一般产品 头程入库
    public function __construct(Commodity $commidity)
    {
        $this->inventoryable = $commidity;
        $this->inventoryChangeCount = $commidity->transferCount;
    }

    public function saveInventories()
    {
        $this->warehouseManager = new WarehouseManager();
        $sourceId = isset($this->externalData['warehouse_entry_id']) ? $this->externalData['warehouse_entry_id'] : null;
        $this->result = $this->warehouseManager->putAway(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            $this->getMeta(),
            null,
            $sourceId,
            $this->getContainerId(),
            $this->getStorageArea(),
            $this->getMaxcount(),
        );

        return $this->result;
    }

    public function doInventorySuccess()
    {
        // 修改清点单状态，
        $stockTakeId = $this->externalData['stocktake_id'];
        /** @var WarehouseEntriesStocktake $stockTake */
        $stockTake = WarehouseEntriesStocktake::query()->find($stockTakeId);
        if ($stockTake == null) {
            throw new LogicException('没有查找到对应清点单');
        }
        // 修改清点单详情的商品上架数量
        $stockTakeItems = WarehouseEntriesStocktakeItem::query()
            ->where('stocktake_id', $stockTakeId)
            ->get();

        /** @var WarehouseEntry $entry */
        $entry = WarehouseEntry::find($this->externalData['warehouse_entry_id']);

        foreach ($stockTakeItems as $takeItem) {
            if ($takeItem->commodity_id == $this->inventoryable->id) {
                // 可能存在一个商品同时上架了两个储位，所以这里累加
                $takeItem->put_item_count += $this->inventoryChangeCount;
                $takeItem->save();

                // 把上架数量回写到 头程items 表里面
                foreach ($entry->items as $item) {
                    if ($item->commodity_id == $this->inventoryable->id) {
                        $item->real_count += $this->inventoryChangeCount;
                        $item->save();
                        break;
                    }
                }
            }
        }

        // 记录上架数量， 回写到头程 item_real_count 属性内
        $entry->item_real_count += $this->inventoryChangeCount;
        $entry->save();
        $stockTake->runEvent('finished');
    }
}
