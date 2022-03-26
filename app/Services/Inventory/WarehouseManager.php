<?php

namespace App\Services\Inventory;

use App\Commodity;
use App\Exceptions\InventoryException;
use App\InventoryLog;
use App\MessageHelper;
use App\Services\Lock\SimpleRoughLock;
use App\WarehousesStorage;
use App\WarehouseStorageRake;
use App\WarehouseStorageStack;

class WarehouseManager
{
    public function __construct()
    {
        $this->init();
    }

    public function init()
    {
    }

    // 设置库存
    public function setCount($commodityId, $warehouseId, $count, $changeMethod)
    {
        try {
            $rackContainer = WarehouseStorageRake::assignContainer($commodityId, $warehouseId, $count);
        } catch (InventoryException $e) {
            $rackContainer = null;
        }

        $maxCountRackCanHold = WarehouseStorageRake::maxContainerHoldCount($commodityId);
        $stackContainer = WarehouseStorageStack::assignBox($commodityId, $warehouseId);

        if ($count > $maxCountRackCanHold) {
            if (!is_null($rackContainer)) {
                $rackContainer->setCount($maxCountRackCanHold, $changeMethod);
            }

            $remainCount = $count - $maxCountRackCanHold;
        } else {
            if ($rackContainer) {
                $rackContainer->setCount($count, $changeMethod);
            }
            $remainCount = 0;
        }

        $stackContainer->setCount($remainCount, $changeMethod);
    }

    // 库存上架
    public function putAway($commodityId, $warehouseId, $count, $changeMethod, $remark = null, $forceStack = false, $putOnAt = null)
    {

        $rackResult = WarehousesStorage::putAway($commodityId, $warehouseId, $count, $changeMethod, $remark, $putOnAt);

        if (!$rackResult) {
            return null;
        }

        $res = [
            'rack' => [
                'fitting_count' => $rackResult['fitting_count'],
                'container_id' => $rackResult['container_id']
            ],
        ];

        return $res;
    }



    // 库存扣减
    public function outbound($commodityId, $warehouseId, $count, $changeMethod, $remark = null, $noException = false)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        //小包库存不再区分流通区及密集区，库存统一计算
        $container = WarehousesStorage::where('commodity_id', $commodityId)
        ->where('warehouse_id', $warehouseId)
        ->orderBy('id', 'asc')
        ->first();

        if (!$container) {
            throw new InventoryException('未找到储位');
        }

        $totalCount = $container->storageCommidty->where('warehouse_id')->sum('mounted_count');

        //库存不足
        if ($totalCount < $count) {
            $commodity = Commodity::find($commodityId);
            MessageHelper::createInsufficientStorageMessage($commodity->user_id, $commodity->SKU);

            if ($noException) {
                return false;
            } else {
                throw new InventoryException('库存不足');
            }
        }

        //扣减库存
        $container->deduceCount($count, $changeMethod, $remark);

        //尝试释放储位
        $container->tryRelease();

        // 剩余数量
        $remainCount = $totalCount - $count;
        $commodity = Commodity::find($commodityId);
        if ($remainCount < $commodity->lower_than) {
            MessageHelper::createLowerThanStorageMessage($commodity->user_id, $commodity->SKU, $commodity->lower_than);
        }

        return true;
    }


    public function transferFromStackToRack($commodityId, $warehouseId)
    {
        $commodity = Commodity::find($commodityId);

        if (is_null($commodity)) {
            return;
        }

        $maxRackCount = WarehouseStorageRake::maxContainerHoldCount($commodityId);

        // 流通区无法存放 不需要转换
        if ($maxRackCount == 0) {
            return;
        }

        $stack = $commodity->stackByWarehouse($warehouseId);
        $rack = $commodity->rackByWarehouse($warehouseId);

        // 没有储位
        if (is_null($rack)) {
            return;
        }

        // 密集区数量
        $stackCount = $commodity->stackCountByWarehouse($warehouseId);

        // 流通区数量
        $rackCount = $commodity->rackCountByWarehouse($warehouseId);

        // 密集区无货
        if ($stackCount == 0) {
            return;
        }

        // 流通区数量小于最大数量的一半
        if ($rackCount < $maxRackCount / 2) {
            // 流通区可以补充的数量
            $needCount = $maxRackCount - $rackCount;

            // 应该补充的数量
            $supplyCount = $stackCount > $needCount ? $needCount : $stackCount;

            \DB::transaction(function () use ($stack, $rack, $supplyCount, $commodity) {
                // 密集区扣除
                $stack->deduceCount($supplyCount, InventoryLog::CHANGE_METHOD_AUTO_TRANSFER);
                // 上架流通区
                $rack->addCount($supplyCount, InventoryLog::CHANGE_METHOD_AUTO_TRANSFER);

                MessageHelper::notifySKUTransfer($commodity->barCode, $supplyCount, $rack->container_id);
            });
        }
    }


}
