<?php

namespace App\Services\Business\Inventory\Manager;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Services\Business\Inventory\WarehouseManager;
use App\Warehouse;
use App\WarehouseStorage;

class ReturnPlanEntryManager extends InventoryManager
{
    // 库存变更业务: 大宗产品 退仓入库
    public function __construct(Commodity $commodity)
    {
        $this->inventoryable = $commodity;
        $this->inventoryChangeCount = $commodity->transferCount;
    }

    public function saveInventories()
    {
        $this->warehouseManager = new WarehouseManager();
        $sourceId = isset($this->externalData['commodity_id']) ? $this->externalData['commodity_id'] : null;
        $storageBatch = $this->externalData['storageBatch'];
        $now = $this->externalData['now'];
        $containerType = $this->externalData['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT;
        $this->result = $this->warehouseManager->putAway(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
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
        /** @var InboundOrderStocktake|null $stockTake */
        $stockTake = InboundOrderStocktake::query()->find($stockTakeId);
        if ($stockTake == null) {
            throw new LogicException(Helper::trans('return-plan-entry.do-inventory-success.stocktake-not-found'));
        }
        // 如果是转运 这里应该分开来处理, 转运不需要清点详情
        // 修改清点单详情的商品上架数量
        $stockTakeItemId = $this->externalData['stocktake_item_id'];
        /** @var InboundOrderStocktakeItem|null  $stockTakeItem */
        $stockTakeItem = InboundOrderStocktakeItem::query()->find($stockTakeItemId);
        if (empty($stockTakeItem)) {
            throw new LogicException(Helper::trans('return-plan-entry.do-inventory-success.stocktake-item-not-exist'));
        }

        /** @psalm-suppress UndefinedMagicPropertyFetch  */
        if ($stockTakeItem->stocktake_id != $stockTakeId) {
            throw new LogicException(Helper::trans('return-plan-entry.do-inventory-success.stocktake-item-mismatch'));
        }

        // 修改清点详情表上架数量
        /** @psalm-suppress UndefinedMagicPropertyFetch   */
        /** @psalm-suppress UndefinedPropertyAssignment    */
        $stockTakeItem->put_item_count += $this->inventoryChangeCount;
        $stockTakeItem->save();

        $stockTake->runEvent('finished');
    }
}
