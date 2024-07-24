<?php

namespace App\Services\Inventory\Manager;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Models\WarehouseEntriesStockTakeBox;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use App\InventoryLog;
use App\Services\Inventory\WarehouseManager;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;


class WarehouseEntryManager extends InventoryManager
{
    // 库存变更业务: 一般产品 头程入库
    public function __construct(Commodity $commidity)
    {
        $this->inventoryable = $commidity;
    }

    public function saveInventories()
    {
        $this->warehouseManager = new WarehouseManager();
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
            $warehouseBox = WarehouseEntryBox::query()->with(['items'])->whereIn('id', explode(',', $transportBoxIds))->get();
            // 设置 tracking
            $trackingNo = InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY . '-' . $entry->entryId;
            $this->result = $this->warehouseManager->transportPutAway(
                $warehouseBox,
                $this->externalData['warehouse_id'],
                InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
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
                InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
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
        // 如果是转运 这里应该分开来处理, 转运不需要清点详情
        if ($stockTake->is_transport) {
            // 提前将头程数据传递过来，在传递过来之前 load 预加载了 items 的数据
            /** @var WarehouseEntry $entry */
            $entry = $this->externalData['entry'] ?? null;
            if (empty($entry)) {
                throw new LogicException('头程单数据异常，请稍后重试');
            }

            // 获取本次上架的头程箱子id
            $boxIds = explode(',', $this->externalData['box_id']);

            // 修改头程箱子详情里面的商品上架数量
            $entry->boxes()->whereIn('id', $boxIds)->each(function ($box) {
                $box->items->each(function ($item) {
                    $item->real_count += $item->count;
                    $item->check($item->count);
                });
            });
        } else {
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
                throw new LogicException('头程单数据异常，请稍后重试');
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
            // 使用悲观锁更新头程items表中的上架数量
            /** @psalm-suppress InaccessibleProperty */
            foreach ($entry->items as $item) {
                if ($item->commodity_id == $this->inventoryable->id) {
                    try {
                        DB::beginTransaction();
                        $affected = $item->lockForUpdate()->where('id', $item->id)->update(['real_count' => $item->real_count + $this->inventoryChangeCount]);
                        if ($affected) {
                            DB::commit();
                            break;
                        } else {
                            DB::rollBack();
                            throw new LogicException('头程单更新数量数据异常，请稍后重试');
                        }
                    } catch (QueryException $e) {
                        DB::rollBack();
                        throw new LogicException('头程单更新数量数据异常，请稍后重试');
                    }
                }
            }
        }

        $stockTake->runEvent('finished');
    }
}
