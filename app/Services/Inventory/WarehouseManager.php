<?php

namespace App\Services\Inventory;

use App\Commodity;
use App\Exceptions\InventoryException;
use App\InventoryLog;
use App\MessageHelper;
use App\Services\Inventory\Logger\Logger;
use App\Services\Inventory\Logger\WarehouseOutboundLogBuilder;
use App\Services\Inventory\Logger\WarehousePutAwayLogBuilder;
use App\Services\Lock\SimpleRoughLock;
use App\WarehousesStorage;

class WarehouseManager
{
    // 库存上架
    public function putAway($commodityId, $warehouseId, $count, $changeMethod, $remark = null, $putOnAt = null, $sourceId = null)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        $container = \DB::transaction(function () use ($commodityId, $warehouseId, $putOnAt, $count, $changeMethod, $remark, $sourceId) {
            $container = WarehousesStorage::tryHold($commodityId, $warehouseId, $count);

            $beforeQuantity = WarehousesStorage::currentTotalCount($container->container_id, $container->warehouse_id);
            $afterQuantity = $beforeQuantity + $count;

            $storageCommodity = $container->createWarehouseStorageCommodity($count, $changeMethod, $putOnAt);

            $log = WarehousePutAwayLogBuilder::getInstance();
            $log->setWarehousesStorageCommodity($storageCommodity);
            $log->setChangeMethod($changeMethod);
            $log->setBeforeQuantity($beforeQuantity);
            $log->setAddQuantity($count);
            $log->setRemark($remark);
            $log->saveLog();

            $log = new InventoryLog([
                'storage_area' => $storageCommodity->id,
                'changeMethod' => $changeMethod,
                'beforeQuantity' => $beforeQuantity,
                'afterQuantity' => $afterQuantity,
                'addQuantity' => $count,
                'deduceQuantity' => 0,
                'containerId' => $container->container_id,
                'commodityId' => $container->commodity_id,
                'user_id' => $storageCommodity->user_id,
                'warehouse_id' => $container->warehouse_id,
                'remark' => $remark,
                'total_quantity' => $afterQuantity
            ]);

            $log->save();

            $storageCommodity->remark = $remark;
            $storageCommodity->source_id = $sourceId;
            $storageCommodity->save();

            return $container;
        });

        return [
            'container_id' => $container->container_id,
            'attempt_count' => $count,
            'fitting_count' => $count,
        ];
    }

    // 库存扣减
    public function outbound($commodityId, $warehouseId, $needCount, $changeMethod, $remark = null)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        $commodity = Commodity::find($commodityId);

        if (!$commodity) {
            throw new InventoryException('找不到产品' . $commodityId);
        }

        /** @var WarehousesStorage $container */
        $container = WarehousesStorage::where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'asc')
            ->first();

        if (!$container) {
            throw new InventoryException('未找到储位');
        }

        // 当前储位可扣库存数
        $mountedTotalCount = 0;
        $storageCommodities = $container->storageCommodity()->where('mounted_count', '>', 0)->get();
        foreach ($storageCommodities as $storageCommodity) {
            $mountedTotalCount += $storageCommodity->mounted_count;
        }

        $sortingCount = $commodity->sortingCountByWarehouse($warehouseId);
        $availableCount = $mountedTotalCount - $sortingCount;

        // 剩余库存数 = 当前储位可扣库存数 - 待扣减库存数
        $remainCount = $mountedTotalCount - $needCount;
        $remainAvailableCount = $availableCount - $needCount;
        // 库存不足
        if ($remainAvailableCount < 0 || $remainCount < 0) {
            MessageHelper::createInsufficientStorageMessage($commodity->user_id, $commodity->SKU, $warehouseId);
            throw new InventoryException('剩余可用库存不足');
        }
        // 库存低于产品最低库存数
        if ($remainAvailableCount < $commodity->lower_than || $remainCount < $commodity->lower_than) {
            MessageHelper::createLowerThanStorageMessage($commodity->user_id, $commodity->SKU, $commodity->lower_than, $warehouseId);
        }

        $remainNeedCount = $needCount;

        \DB::transaction(function () use ($container, $storageCommodities, $mountedTotalCount, $remainNeedCount, $changeMethod, $remark) {
            foreach ($storageCommodities as $storageCommodity) {
                // 当前批次库存
                $storageCommodityCount = $storageCommodity->mounted_count;

                if ($remainNeedCount >= $storageCommodityCount) {
                    $currentDeduceCount = $storageCommodityCount;
                } else {
                    $currentDeduceCount = $remainNeedCount;
                }

                // 储位当前总库存
                $beforeQuantity = $mountedTotalCount;
                // 储位当前总库存减去出库数量
                $afterQuantity = $beforeQuantity - $currentDeduceCount;
                $log = WarehouseOutboundLogBuilder::getInstance();
                $log->setWarehousesStorageCommodity($storageCommodity);
                $log->setChangeMethod($changeMethod);
                $log->setBeforeQuantity($beforeQuantity);
                $log->setDeduceQuantity($currentDeduceCount);
                $log->setRemark($remark);
                $log->saveLog();
                $log = new InventoryLog([
                    'storage_area' => $storageCommodity->id,
                    'changeMethod' => $changeMethod,
                    'beforeQuantity' => $beforeQuantity,
                    'afterQuantity' => $afterQuantity,
                    'addQuantity' => 0,
                    'deduceQuantity' => $currentDeduceCount,
                    'containerId' => $storageCommodity->container_id,
                    'commodityId' => $storageCommodity->commodity_id,
                    'user_id' => $storageCommodity->user_id,
                    'warehouse_id' => $storageCommodity->warehouse_id,
                    'remark' => $remark,
                    'total_quantity' => $afterQuantity
                ]);
                $log->save();

                $storageCommodity->mounted_count = $storageCommodityCount - $currentDeduceCount;
                $storageCommodity->save();
                $storageCommodity->tryRelease();

                // 剩余待扣减库存数 减去 当前批次已扣减库存数
                $remainNeedCount -= $currentDeduceCount;
                // 储位当前总库存 减去 当前批次已扣减库存数
                $mountedTotalCount -= $currentDeduceCount;
                // 剩余待扣减库存数为0；结束扣减；
                if ($remainNeedCount <= 0) {
                    break;
                }
            }

            $container->tryRelease();
        });


        return $container;
    }
}
