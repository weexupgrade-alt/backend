<?php

namespace App\Services\Inventory\Manager;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Warehouse;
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
        $now = $this->externalData['now'];
        $storageBatch = $this->externalData['storageBatch'];
        // 储位类型
        $containerType = $this->externalData['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT;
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
            $storageBatch,
            $now,
            $containerType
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
        $stockTakeItemId = $this->externalData['stocktake_item_id'];
        /** @var WarehouseEntriesStocktakeItem  $stockTakeItem */
        $stockTakeItem = WarehouseEntriesStocktakeItem::query()->find($stockTakeItemId);
        if (empty($stockTakeItem)) {
            throw new LogicException('清点详情不存在');
        }

        /** @psalm-suppress UndefinedMagicPropertyFetch  */
        if ($stockTakeItem->stocktake_id != $stockTakeId) {
            throw new LogicException('清点详情和清点单对应不上');
        }

        // 提前将头程数据传递过来，在传递过来之前 load 预加载了 items 的数据
        /** @var WarehouseEntry $entry */
        $entry = $this->externalData['entry'] ?? null;
        if (empty($entry)) {
            $entry = WarehouseEntry::query()->find($this->externalData['warehouse_entry_id']);
        }
        $entry->load('items');

        // 修改清点详情表上架数量
        /** @psalm-suppress UndefinedMagicPropertyFetch   */
        /** @psalm-suppress UndefinedPropertyAssignment    */
        $stockTakeItem->put_item_count += $this->inventoryChangeCount;
        $stockTakeItem->save();

        // 把上架数量回写到 头程items 表里面
        /** @psalm-suppress InaccessibleProperty */
        foreach ($entry->items as $item) {
            if ($item->commodity_id == $this->inventoryable->id) {
                $item->real_count += $this->inventoryChangeCount;
                $item->save();
                break;
            }
        }

        $stockTake->runEvent('finished');
    }
}
