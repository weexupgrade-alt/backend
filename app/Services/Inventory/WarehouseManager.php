<?php

namespace App\Services\Inventory;

use App\Commodity;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\InventoryLog;
use App\MessageHelper;
use App\Services\Inventory\Logger\Logger;
use App\Services\Inventory\Logger\WarehouseOutboundLogBuilder;
use App\Services\Inventory\Logger\WarehousePutAwayLogBuilder;
use App\Services\Inventory\Manager\InventoryManager;
use App\Services\Lock\SimpleRoughLock;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;

class WarehouseManager
{
    // 库存上架
    public function putAway($commodityId, $warehouseId, $count, $changeMethod, $remark = null, $putOnAt = null, $sourceId = null, $containerId = null, $storageArea = null, $maxcount = 0)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
        $container = \DB::transaction(function () use ($commodityId, $warehouseId, $putOnAt, $count, $changeMethod, $remark, $sourceId, $containerId, $storageArea, $maxcount) {
            // 查找到上架储位信息
            $container = WarehousesStorage::tryHold($commodityId, $warehouseId, $count, $containerId);

            $beforeQuantity = WarehousesStorage::currentTotalCount($container->container_id, $container->warehouse_id);
            $afterQuantity = $beforeQuantity + $count;
            $beforeMaxCount = $container->maxcount;
            $afterMaxCount = $maxcount;
            // 设置储位最大容量
            $container->setMaxCount($afterMaxCount);

            $storageCommodity = $container->createWarehouseStorageCommodity($count, $changeMethod, $storageArea, $putOnAt);

            // 更新批次id 和 上架时间
            if (empty($container->take_batch_id) || empty($container->take_batch_time)) {
                $container->take_batch_id = $storageCommodity->id;
                $container->take_batch_time = $storageCommodity->put_on_at;
                $container->save();
            }

            // 记录出入库日志
            $log = WarehousePutAwayLogBuilder::getInstance();
            $log->setWarehousesStorageCommodity($storageCommodity);
            $log->setChangeMethod($changeMethod);
            $log->setBeforeQuantity($beforeQuantity);
            $log->setAddQuantity($count);
            $log->setRemark($remark);
            $log->setBeforeMaxCount($beforeMaxCount);
            $log->setAfterMaxCount($afterMaxCount);
            $log->saveLog();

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

        /** @var Commodity|null $commodity */
        $commodity = Commodity::find($commodityId);

        if (!$commodity) {
            throw new InventoryException('找不到产品' . $commodityId);
        }
        $area = $commodity->getOutboundArea($warehouseId);

        $containers = WarehousesStorage::where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->where('storage_area', $area)
            ->orderBy('id', 'asc')
            ->get();

        if ($containers->count() == 0) {
            throw new InventoryException('未找到储位');
        }

        $storageCommodities = []; //扣减批次
        // 校验：流通区只可能有一个储位，如果多个抛出异常
        if ($area == Warehouse::AREA_RACK && $containers->count() > 1) {
            throw new InventoryException("商品：{$commodity->SKU} 在仓库：{$warehouseId} 有多个流通区储位");
        } elseif ($area == Warehouse::AREA_RACK) {
            $storageCommodities = $containers->first()->storageCommodity()->where('mounted_count', '>', 0)->get();
        } elseif ($area == Warehouse::AREA_STACK) {
            $storageCommodities = WarehousesStorageCommodity::getByContainerIdsOrderByContainerAndPutOnAt(
                $containers->pluck('container_id')->toArray(),
                $warehouseId
            );
        }

        // 流通区或者密集区总库存
        $areaTotalCount = $commodity->totalCountByWarehouse($warehouseId, $area);
        $sortingCount = $commodity->sortingCountByWarehouse($warehouseId);
        $availableCount = $areaTotalCount - $sortingCount;
        $totalCount = $commodity->totalCountByWarehouse($warehouseId); //流通区+密集区总库存，记录日志用

        // 剩余库存数 = 当前储位可扣库存数 - 待扣减库存数
        $remainCount = $areaTotalCount - $needCount;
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

        \DB::transaction(function () use ($containers, $storageCommodities, $totalCount, $remainNeedCount, $changeMethod, $remark) {
            foreach ($storageCommodities as $storageCommodity) {
                // 当前批次库存
                $storageCommodityCount = $storageCommodity->mounted_count;

                if ($remainNeedCount >= $storageCommodityCount) {
                    $currentDeduceCount = $storageCommodityCount;
                } else {
                    $currentDeduceCount = $remainNeedCount;
                }

                // 储位当前总库存
                $beforeQuantity = $totalCount;
                // 储位当前总库存减去出库数量
                $log = WarehouseOutboundLogBuilder::getInstance();
                $log->setWarehousesStorageCommodity($storageCommodity);
                $log->setChangeMethod($changeMethod);
                $log->setBeforeQuantity($beforeQuantity);
                $log->setDeduceQuantity($currentDeduceCount);
                $log->setBeforeMaxCount($storageCommodity->container->maxcount);
                $log->setAfterMaxCount($storageCommodity->container->maxcount);
                $log->setRemark($remark);
                $log->saveLog();

                $storageCommodity->mounted_count = $storageCommodityCount - $currentDeduceCount;
                $storageCommodity->save();
                $storageCommodity->tryRelease();

                // 剩余待扣减库存数 减去 当前批次已扣减库存数
                $remainNeedCount -= $currentDeduceCount;
                // 储位当前总库存 减去 当前批次已扣减库存数
                $totalCount -= $currentDeduceCount;
                // 剩余待扣减库存数为0；结束扣减；
                if ($remainNeedCount <= 0) {
                    break;
                }
            }

            foreach ($containers as $container) {
                $container->tryRelease();
            }
        });

        return $containers;
    }
}
