<?php

namespace App\Services\Business\Inventory\Manager;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrderStocktake;
use App\InventoryLog;
use App\Services\Business\Inventory\WarehouseManager;

class ReturnOrderManager extends InventoryManager
{
    // 库存变更业务: 一般产品 退件认领
    public function __construct(Commodity $commidity)
    {
        $this->inventoryable        = $commidity;
        $this->inventoryChangeCount = $commidity->transferCount;
    }

    public function saveInventories()
    {
        $this->warehouseManager = new WarehouseManager();

        $remark = null;
        $sourceId = null;
        if (isset($this->externalData['order'])) {
            $remark = '订单号：' . $this->externalData['order']->orderId;
            $sourceId = $this->externalData['order']->id;
        }

        $storageBatch = $this->externalData['storageBatch'];
        $now = $this->externalData['now'];
        $containerType = $this->externalData['container_type'] ?? null;
        $this->result = $this->warehouseManager->putAway(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            InventoryLog::CHANGE_METHOD_RETURN_ORDER,
            $remark,
            null,
            $sourceId,
            $this->getContainerId(),
            $this->getStorageArea(),
            $this->getMaxcount(),
            $storageBatch,
            $now,
            $containerType,
        );

        return $this->result;
    }

    public function doInventorySuccess()
    {
        // 修改清点单状态，
        $stockTakeId = $this->externalData['stocktake_id'];
        /** @var InboundOrderStocktake $stockTake */
        $stockTake = InboundOrderStocktake::query()->find($stockTakeId);
        if ($stockTake == null) {
            throw new LogicException(Helper::trans('return-order.do-inventory-success.stocktake-not-found'));
        }
        $stockTake->runEvent('finished');
    }
}
