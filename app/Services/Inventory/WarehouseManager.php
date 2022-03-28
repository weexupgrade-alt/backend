<?php

namespace App\Services\Inventory;

use App\Commodity;
use App\Exceptions\InventoryException;
use App\MessageHelper;
use App\Services\Lock\SimpleRoughLock;
use App\WarehousesStorage;

class WarehouseManager
{
    // 库存上架
    public function putAway($commodityId, $warehouseId, $count, $changeMethod, $remark = null, $putOnAt = null)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        $container = WarehousesStorage::tryHold($commodityId, $warehouseId, $count);

        $container->addCount($count, $changeMethod, $remark, $putOnAt);

        return [
            'container_id' => $container->container_id,
            'attempt_count' => $count,
            'fitting_count' => $count,
        ];
    }

    // 库存扣减
    public function outbound($commodityId, $warehouseId, $count, $changeMethod, $remark = null, $noException = false)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        $commodity = Commodity::find($commodityId);

        if (!$commodity) {
            throw new InventoryException('找不到产品' . $commodityId);
        }

        $container = WarehousesStorage::where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'asc')
            ->first();

        if (!$container) {
            throw new InventoryException('未找到储位');
        }

        $totalCount = $container->storageCommodity->where('warehouse_id')->sum('mounted_count');

        $remainCount = $totalCount < $count;

        //库存不足
        if ($remainCount) {
            MessageHelper::createInsufficientStorageMessage($commodity->user_id, $commodity->SKU);

            if ($noException) {
                return null;
            } else {
                throw new InventoryException('库存不足');
            }
        }

        if ($remainCount < $commodity->lower_than) {
            MessageHelper::createLowerThanStorageMessage($commodity->user_id, $commodity->SKU, $commodity->lower_than);
        }

        //扣减库存
        $container->deduceCount($count, $changeMethod, $remark);
        //尝试释放储位
        $container->tryRelease();

        return $container;
    }
}
