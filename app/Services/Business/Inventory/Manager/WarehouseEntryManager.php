<?php

namespace App\Services\Business\Inventory\Manager;

use App\Commodity;
use App\Helper;
use App\Exceptions\LogicException;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\InventoryLog;
use App\Services\Business\Inventory\WarehouseManager;
use App\Warehouse;
use Illuminate\Database\QueryException;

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
        // 是否转运参数传递
        $isTransport = $this->externalData['is_transport'] ?? null;
        // 在这一步整理转运的箱子数据，不同的上架形式转运的数据来源可能不用
        $transportBoxIds = $this->externalData['box_id'] ?? [];
        // 如果是转运 则走转运上架，如果是普通上架则走普通上架
        if (!is_null($isTransport) && $isTransport == true) {
            if (!in_array('is_full', $this->externalData)) {
                throw new LogicException(Helper::trans('warehouse-entry.save-inventories.is-full-required'));
            }
            // 是否放满参数传递
            $isFull = $this->externalData['is_full'];
            // 根据箱子号 去查询对应头程箱子数据
            $warehouseBox = InboundOrderBox::query()->with(['items'])
                ->whereIn('id', explode(',', $transportBoxIds))->get();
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
        /** @var InboundOrderStocktake $stockTake */
        $stockTake = InboundOrderStocktake::query()->find($stockTakeId);
        if ($stockTake == null) {
            throw new LogicException(Helper::trans('warehouse-entry.do-inventory-success.stocktake-not-found'));
        }
        // 如果是转运 这里应该分开来处理, 转运不需要清点详情
        if ($stockTake->is_transport) {
            // 提前将头程数据传递过来，在传递过来之前 load 预加载了 items 的数据
            /** @var InboundOrder $entry */
            $entry = $this->externalData['entry'] ?? null;
            if (empty($entry)) {
                throw new LogicException(Helper::trans('warehouse-entry.do-inventory-success.entry-data-error'));
            }

            // 获取本次上架的头程箱子id
            $boxIds = explode(',', $this->externalData['box_id']);

            // 修改头程箱子详情里面的商品上架数量
            $entry->boxes()->whereIn('id', $boxIds)->each(function ($box) {
                // 修改箱子状态
                $box->state = InboundOrderBox::STATE_CHECKED;
                $box->save();
                $box->items->each(function ($item) {
                    //$item->real_count += $item->count;
                    $item->check($item->count);
                });
            });
        } else {
            // 修改清点单详情的商品上架数量
            $stockTakeItemId = $this->externalData['stocktake_item_id'];
            /** @var InboundOrderStocktakeItem $stockTakeItem */
            $stockTakeItem = InboundOrderStocktakeItem::query()->find($stockTakeItemId);
            if (empty($stockTakeItem)) {
                throw new LogicException(Helper::trans('warehouse-entry.do-inventory-success.stocktake-item-not-found'));
            }

            /** @psalm-suppress UndefinedMagicPropertyFetch */
            if ($stockTakeItem->stocktake_id != $stockTakeId) {
                throw new LogicException(Helper::trans('warehouse-entry.do-inventory-success.stocktake-item-mismatch'));
            }

            // 提前将头程数据传递过来，在传递过来之前 load 预加载了 items 的数据
            /** @var InboundOrder $entry */
            $entry = $this->externalData['entry'] ?? null;
            if (empty($entry)) {
                throw new LogicException(Helper::trans('warehouse-entry.do-inventory-success.entry-data-error'));
            }
            $entry->load('items');

            // 修改清点详情表上架数量
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            /** @psalm-suppress UndefinedPropertyAssignment */
            $stockTakeItem->put_item_count += $this->inventoryChangeCount;
            $stockTakeItem->save();

            // 这里要改一下，根据本次上架的箱子号来填写进来对应的 real_count 和 mounted_count
            // 本次上架的数量
            $inventoryChangeCount = $this->inventoryChangeCount;
            // 本次上架的产品
            $commodityId = $this->inventoryable->id;
            // 本次上架的箱号
            $boxIds = explode(',', $stockTakeItem->box_id);
            // 找到对应箱号
            $boxes = $entry->boxes->filter(function ($box) use ($boxIds) {
                return in_array($box->boxId, $boxIds);
            });
            // 整理一下本次上架操作，涉及头程的哪个item，回写 real_count 和 mounted_count
            if ($boxes->isEmpty()) {
                // 如果箱号有问题，那么这里就不根据箱号来拿产品了，直接拿所有产品去找本次上架的产品
                $items = $entry->items->filter(fn($item) => $item->commodity_id == $commodityId);
            } else {
                $boxes->each(function ($box) {
                    // 修改箱子状态
                    $box->state = InboundOrderBox::STATE_CHECKED;
                    $box->save();
                });
                $items = $boxes->flatMap(function ($box) use ($commodityId) {
                    return $box->items->filter(fn($item) => $item->commodity_id == $commodityId);
                });
            }
            // 整理好要填写的产品数据，开始陆续插入 real_count  和 mounted_count
            $items->each(function ($item) use (&$inventoryChangeCount) {
                // 在之前就已经回写完了
                if ($inventoryChangeCount <= 0) {
                    return;
                }
                try {
                    $affected = InboundOrderBoxItem::query()->where('id', $item->id)->lockForUpdate()->first();
                    // 回写满了，跳过本次回写
                    if ($affected->real_count >= $affected->count) {
                        return;
                    }
                    // 计算还能回写数量
                    $continueQuantity = $affected->count - $affected->real_count;
                    $writeQuantity = min($inventoryChangeCount, $continueQuantity);

                    // 更新字段
                    $affected->real_count += $writeQuantity;
                    $affected->mounted_count += $writeQuantity;
                    $affected->save();

                    // 减少剩余可写数量
                    $inventoryChangeCount -= $writeQuantity;
                } catch (QueryException $e) {
                    throw new LogicException(Helper::trans('warehouse-entry.do-inventory-success.entry-update-error'));
                }
            });

            // 清点是存在可以超量清点的情况，所以超量的清点数量，累加在最后一个 item内，保证 所有的item，real_count总量是能够对得上上架数量的
            if ($inventoryChangeCount > 0) {
                $targetItem = $items->last(); // 或者 $items->last() 根据需求选择
                if ($targetItem) {
                    try {
                        $affected = InboundOrderBoxItem::query()
                            ->where('id', $targetItem->id)
                            ->lockForUpdate()
                            ->first();

                        // 累加剩余数量
                        $affected->real_count += $inventoryChangeCount;
                        $affected->mounted_count += $inventoryChangeCount;
                        $affected->save();

                        // 重置剩余数量
                        $inventoryChangeCount = 0;
                    } catch (QueryException $e) {
                        throw new LogicException(Helper::trans('warehouse-entry.do-inventory-success.entry-update-error'));
                    }
                }
            }
        }

        if ($stockTake->status != InboundOrderStocktake::STATUS_FINISHED) {
            // 清点单不能够在直接完成，需要看下清点详情内的产品是否全部完成
            $isAllFinished = true;
            $stockTake->items->each(function ($item) use (&$isAllFinished) {
                if ($item->put_item_count < $item->count) {
                    $isAllFinished = false;
                }
            });
            // 这里只有非转运需要这个判断
            if ($isAllFinished || $stockTake->is_transport) {
                $stockTake->runEvent('finished');
            }
        }
    }
}
