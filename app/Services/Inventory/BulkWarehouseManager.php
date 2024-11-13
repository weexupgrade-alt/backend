<?php

namespace App\Services\Inventory;

use App\BulkCommodity;
use App\BulkCommodityDiscardRecord;
use App\BulkOutboundOrder;
use App\BulkStorageHistory;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Helper;
use App\InventoryLog;
use App\MessageHelper;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OutboundOrder;
use App\Services\Inventory\Logger\BulkWarehouseOutboundLogBuilder;
use App\Services\Inventory\Logger\BulkWarehousePutAwayLogBuilder;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Services\Lock\SimpleRoughLock;
use App\Services\Notify\Feishu;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * @deprecated 将会全部走 WarehouseManager
 */
class BulkWarehouseManager
{
    // 转运相关库存上架
    public function transportPutAway($warehouseBox, $warehouseId, $changeMethod, $remark = null, $putOnAt = null, $sourceId = null, $containerId = null, $storageArea = null, $storageBatch = null, $now = null, $containerType = null, $isFull = null, $isTruck = null, $trackingNo = null)
    {
        Helper::deprecatedLog('BulkWarehouseManager::transportPutAway');
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING);
        $maxCount = 0;
        /**
         * 转运上架 这里分为几步，
         * 1. 首先根据传入的储位进行占据或者继续上架
         * 2. 循环箱子数据 创建箱子相关数据内容
         * 3. 循环箱子内物品数据，进行物品相关的库存变更以及上架
         * 4. 处理上架的一些其他项 比如出入库日志，一些锁定等
         */
        $container = DB::transaction(function () use ($warehouseBox, $warehouseId, $putOnAt, $changeMethod, $remark, $sourceId, $containerId, $storageArea, $storageBatch, $now, $containerType, $isTruck, $trackingNo, &$maxCount, $isFull) {
            // 替换下变量名，更容易理解。
            $source = $changeMethod;
            /**
             * 查找到上架储位信息， 转运这里是要上一大批商品的， 所以这里商品id传递 0
             * 这里传递 count 并不是最终上架的 count，所以先传入一个站位
             */
            /** @var BulkWarehouseStorage|null $container */
            list($container, $isNewStorage) = BulkWarehouseStorage::newTryHold(0, $warehouseId, 1, $containerId, $storageArea, $containerType, true, $storageBatch->user_id);
            // 处理是否放满的逻辑
            if (boolval($isFull) === true) {
                $container->is_full = $isFull;
                $container->save();
            }
            // 如果是首次上架，紧接着就创建储位占据历史
            if ($isNewStorage) {
                // 储位占据历史 需要根据来源来进行一些判断处理
                // 退仓、和转运的储位费，在这里就先登记免租期。其它的靠其它逻辑控制。
                $transportTypes = [BulkWarehouseStorage::TYPE_TRANSPORT_BOX, BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK];
                // 小包没有退仓入库，所以这里只判断转运的情况 ，但是小包暂时没有转运，所以以下逻辑只是为了未来方便统一放这里
                if (
                    $source === BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY
                    || ($source === BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY && in_array($container->type, $transportTypes))
                ) {
                    $nextPaidAt = Carbon::now()->startOfHour()->addDays(BulkStorageHistory::FREE_DAYS);
                } else {
                    $nextPaidAt = $now;
                }
                $container->histories()->create([
                    'user_id' => $storageBatch->user_id,
                    'type' => $isTruck ? BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK : BulkWarehouseStorage::TYPE_TRANSPORT_BOX,
                    'source' => $source,
                    'held_at' => $now,
                    // 最后扣费时间 null
                    'last_paid_at' => null,
                    'next_paid_at' => $nextPaidAt,
                ]);
            }

            // 开始第二步处理箱子内商品数据
            foreach ($warehouseBox as $box) {
                /**
                 * 转运是整箱进来了，肯定是新的箱子，不存在往旧的箱子里面继续存放
                 * 直接创建对应的箱子数据
                 */
                $storageBox = $container->storageBoxes()->create([
                    'storage_area' => $storageArea,
                    'tracking_no' => $trackingNo,
                    'box_id' => $box->boxId
                ]);
                // 转运需要处理 储位箱子和头程箱子的对应关系
                $storageBox->boxMap()->updateOrCreate(
                    ['bulk_warehouse_entry_box_id' => $box->id],
                    ['bulk_warehouse_entry_box_id' => $box->id]
                );
                // 开始循环处理详细的商品数据
                foreach ($box->items as $boxItem) {
                    $commodityId = $boxItem->commodity_id;
                    $count = $boxItem->count;

                    $maxCount += $count;
                    // 这个 锁定下放到这里
                    $lock = BulkCommodity::banByConcurrency($commodityId, $warehouseId, 'putAway');
                    // 拿取一些商品信息
                    $commodity = BulkCommodity::query()->where('id', $boxItem->commodity_id)->firstOrFail();
                    $commodityWarehouse = $commodity->commodityWarehouse($warehouseId, true);
                    $beforeQuantity = $commodityWarehouse->total_mounted_count;
                    $beforeMaxCount = $container->maxcount !== null ? $container->maxcount : 0;
                    $afterMaxCount = 0;

                    // 占据储位之前，创建批次记录
                    BulkWarehousesPutCommodityBatch::tryGenerate($storageBatch, $commodityId);
                    // 创建对应的批次（箱子商品）数据
                    $storageCommodity = $container->createWarehouseStorageCommodity($count, $changeMethod, $storageArea, $storageBox, $storageBatch, $now, $commodity->id, $putOnAt);

                    // 更新批次id 和 上架时间
                    if (empty($container->take_batch_id) || empty($container->take_batch_time)) {
                        $container->take_batch_id = $storageCommodity->id;
                        $container->take_batch_time = $storageCommodity->put_on_at;
                        $container->save();
                    } elseif (!empty($container->take_batch_time) && $container->take_batch_time > $storageCommodity->put_on_at) {
                        // 大转小等场景下，转过来的批次，上架时间可能早于当前储位最老批次，也需要更新
                        $container->take_batch_id = $storageCommodity->id;
                        $container->take_batch_time = $storageCommodity->put_on_at;
                        $container->save();
                    }
                    // 去除储位推荐缓存，商品每上架一次，推荐策略都有可能不同
                    // 所以商品执行上架操作之后，要清除这个推荐缓存，再次拿取商品的推荐储位的时候，应该根据最新的情况来决定推荐哪些储位
                    // 有序集合里面数据清空不清空都影响不大，这里选择让有序集合数据自然过期。
                    $cacheKey = vsprintf(ShelvesManager::RECENT_SHELVES_REDIS_KEY_FOR_COMMODITY_ID_AND_WAREHOUSE_ID, [
                        $commodityId,
                        $warehouseId,
                    ]);

                    Redis::del($cacheKey);

                    // 记录出入库日志
                    $log = BulkWarehousePutAwayLogBuilder::getInstance();
                    $log->setStorageArea($storageArea);
                    $log->setWarehousesStorageCommodity($storageCommodity);
                    $log->setChangeMethod($changeMethod);
                    $log->setBeforeQuantity($beforeQuantity);
                    $log->setAddQuantity($count);
                    $log->setRemark($remark);
                    $log->setBeforeMaxCount($beforeMaxCount ?? 0);
                    $log->setAfterMaxCount($afterMaxCount);
                    $log->setContainerType($containerType);
                    $log->setEvent('bulk-commodity-storage-change');
                    $log->setContainerId($container->id);
                    $log->newSaveLog();

                    $storageCommodity->remark = $remark;
                    $storageCommodity->source_id = $sourceId;
                    $storageCommodity->save();

                    // 更新 total_mounted_count
                    $commodity->addWarehouseMountedCount($count, $warehouseId);

                    // 在这一步接触锁定
                    BulkCommodity::releaseLock($lock, $commodityId, 'putAway');
                }
            }
            return $container;
        });

        return [
            'container_id' => $container->container_id,
            'attempt_count' => $maxCount,
            'fitting_count' => $maxCount,
        ];
    }

    public function putAway($commodityId, $warehouseId, $count, $changeMethod, $remark = null, $putOnAt = null, $sourceId = null, $containerId = null, $storageArea = null, $maxcount = 0, $storageBatch = null, $now = null, $containerType = null)
    {
        Helper::deprecatedLog('BulkWarehouseManager::putAway');
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING);

        $lock = BulkCommodity::banByConcurrency($commodityId, $warehouseId, 'putAway');

        $container = DB::transaction(function () use ($commodityId, $warehouseId, $putOnAt, $count, $changeMethod, $remark, $sourceId, $containerId, $storageArea, $maxcount, $storageBatch, $now, $containerType) {
            // 替换下变量名，更容易理解。
            $source = $changeMethod;
            // 占据储位之前，创建批次记录
            BulkWarehousesPutCommodityBatch::tryGenerate($storageBatch, $commodityId);

            // 查找到上架储位信息
            /** @var BulkWarehouseStorage|null $container */
            list($container, $isNewStorage) = BulkWarehouseStorage::newTryHold($commodityId, $warehouseId, $count, $containerId, $storageArea, $containerType, false, $storageBatch->user_id);

            // 是否要填充下次扣费时间，现在只有退仓和转运需要填充这个下次扣费时间
            $isFillNextPaidAt = false;
            $nextPaidAt = $now;
            // 如果是首次上架，紧接着就创建储位占据历史
            if ($isNewStorage) {
                // 储位占据历史 需要根据来源来进行一些判断处理
                // 退仓、和转运的储位费，在这里就先登记免租期。其它的靠其它逻辑控制。
                $transportTypes = [BulkWarehouseStorage::TYPE_TRANSPORT_BOX, BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK];
                // 小包没有退仓入库，所以这里只判断转运的情况 ，但是小包暂时没有转运，所以以下逻辑只是为了未来方便统一放这里
                if (
                    $source === BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY
                    || ($source === BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY && in_array($container->type, $transportTypes))
                ) {
                    $nextPaidAt = Carbon::now()->startOfHour()->addDays(BulkStorageHistory::FREE_DAYS);
                    $isFillNextPaidAt = true;
                } else {
                    $nextPaidAt = $now;
                }
                $container->histories()->create([
                    'user_id' => $storageBatch->user_id,
                    'type' => BulkWarehouseStorage::TYPE_BOX,
                    'source' => $source,
                    'held_at' => $now,
                    // 最后扣费时间 null
                    'last_paid_at' => null,
                    'next_paid_at' => $nextPaidAt,
                ]);
            }
            // 除了退仓和转运 其他的上架不写下次扣费时间，通过系统自己来计算
            if (!$isFillNextPaidAt) {
                $nextPaidAt = null;
            }

            $commodity = BulkCommodity::where('id', $commodityId)->firstOrFail();
            $commodityWarehouse = $commodity->commodityWarehouse($warehouseId, true);
            $beforeQuantity = $commodityWarehouse->total_mounted_count;
            $beforeMaxCount = $container->maxcount;
            $afterMaxCount = $maxcount;
            // 设置储位最大容量
            $container->setMaxCount($afterMaxCount);

            /**
             * 创建对应的箱子数据
             */
            $storageBox = $container->createOrFindStorageBox($isNewStorage);

            // 创建对应的批次（箱子商品）数据
            $storageCommodity = $container->createWarehouseStorageCommodity($count, $changeMethod, $storageArea, $storageBox, $storageBatch, $now, $commodity->id, $putOnAt, $nextPaidAt);

            // 更新批次id 和 上架时间
            if (empty($container->take_batch_id) || empty($container->take_batch_time)) {
                $container->take_batch_id = $storageCommodity->id;
                $container->take_batch_time = $storageCommodity->put_on_at;
                $container->save();
            } elseif (!empty($container->take_batch_time) && $container->take_batch_time > $storageCommodity->put_on_at) {
                // 大转小等场景下，转过来的批次，上架时间可能早于当前储位最老批次，也需要更新
                $container->take_batch_id = $storageCommodity->id;
                $container->take_batch_time = $storageCommodity->put_on_at;
                $container->save();
            }

            // 去除储位推荐缓存，商品每上架一次，推荐策略都有可能不同
            // 所以商品执行上架操作之后，要清除这个推荐缓存，再次拿取商品的推荐储位的时候，应该根据最新的情况来决定推荐哪些储位
            // 有序集合里面数据清空不清空都影响不大，这里选择让有序集合数据自然过期。
            $cacheKey = vsprintf(ShelvesManager::RECENT_SHELVES_REDIS_KEY_FOR_COMMODITY_ID_AND_WAREHOUSE_ID, [
                $commodityId,
                $warehouseId,
            ]);
            Redis::del($cacheKey);

            // 记录出入库日志
            $log = BulkWarehousePutAwayLogBuilder::getInstance();
            $log->setStorageArea($storageArea);
            $log->setWarehousesStorageCommodity($storageCommodity);
            $log->setChangeMethod($changeMethod);
            $log->setBeforeQuantity($beforeQuantity);
            $log->setAddQuantity($count);
            $log->setRemark($remark);
            $log->setBeforeMaxCount($beforeMaxCount ?? 0);
            $log->setAfterMaxCount($afterMaxCount);
            $log->setContainerType($containerType);
            $log->setEvent('bulk-commodity-storage-change');
            $log->setContainerId($container->id);
            $log->newSaveLog();

            $storageCommodity->remark = $remark;
            $storageCommodity->source_id = $sourceId;
            $storageCommodity->save();

            // 更新 total_mounted_count
            $commodity->addWarehouseMountedCount($count, $warehouseId);
            return $container;
        });

        BulkCommodity::releaseLock($lock, $commodityId, 'putAway');

        return [
            'container_id' => $container->container_id,
            'attempt_count' => $count,
            'fitting_count' => $count,
        ];
    }

    /**
     * 储位3.0中，按照下架方案来出库的，统一走这个函数
     * @deprecated 将会全部走 WarehouseManager::outbound 方法
     * 之所以还没删除，是因为还需要测试 对照逻辑是否一致
     */
    public function outbound($commodityId, $warehouseId, $needCount, $changeMethod, $sourceId, $sourceType, $remark = null, $meta = [])
    {
        Helper::deprecatedLog('BulkWarehouseManager::outbound');
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        /** @var BulkCommodity|null $commodity */
        $commodity = BulkCommodity::find($commodityId);

        if (!$commodity) {
            throw new InventoryException('找不到产品' . $commodityId);
        }

        $sourceType = [$sourceType];
        if ($sourceType == WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE){
            $sourceType = [WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE, WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE];
        }

        Helper::writeLog('backlog', 'outbound: ' . $commodityId . ' '
            . $warehouseId . ' ' . $needCount . ' ' . $changeMethod . ' ' . $sourceId);
        // 找出下架方案
        $backLogs = WarehousesStorageCommoditiesBacklog::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $warehouseId,
            'source_id' => $sourceId,
            'source' => $sourceType,
            'status' => WarehousesStorageCommoditiesBacklog::STATUS_DRAFT,
        ])->get();

        Helper::writeLog('backlog', $backLogs);
        if ($backLogs->isEmpty()) {
            $message = "出库任务 {$sourceId}, {$sourceType} 未有下架方案";
            if ($sourceType == WarehousesStorageCommoditiesBacklog::SOURCE_ORDER) {
                /** @var OutboundOrder $order */
                $order = OutboundOrder::find($sourceId);
                $message = "订单 {$sourceId}, {$order->orderId} 未有下架方案";
            }
            Helper::writeLog('backlog', $message);
            Feishu::sendNotifyText($message, Feishu::LEVEL_ERROR);
            throw new InventoryException($message);
        }

        $sortingCount = $commodity->sortingCountByWarehouse($warehouseId);

        \DB::transaction(function () use ($meta, $needCount, $sortingCount, $warehouseId, $commodity, $backLogs, $changeMethod, $remark) {

            $commodityWarehouse = $commodity->commodityWarehouse($warehouseId, true);
            $beforeQuantity = $commodityWarehouse->total_mounted_count;
            $availableCount = $beforeQuantity - $sortingCount;

            // 剩余库存数 = 当前储位可扣库存数 - 待扣减库存数
            $remainAvailableCount = $availableCount - $needCount;

            Helper::writeLog('backlog', "sortingCount: $sortingCount, availableCount: $availableCount, beforeQuantity: $beforeQuantity , remainAvailableCount: $remainAvailableCount");

            // 库存低于产品最低库存数
            if ($remainAvailableCount < $commodity->lower_than) {
                MessageHelper::createLowerThanStorageMessage($commodity->user_id, $commodity->SKU, $commodity->lower_than, $warehouseId);
            }

//            $remainNeedCount = $needCount;
            foreach ($backLogs as $backLog) {
                // 修改下架方案状态
                $backLog->status = WarehousesStorageCommoditiesBacklog::STATUS_CONFIRM;
                $backLog->save();
                Helper::writeLog('backlog', $backLog);

                // 批次扣减库存，及释放储位
                $batch = $backLog->batch;
                Helper::writeLog('backlog', 'current batch: ');
                Helper::writeLog('backlog', $batch);
                $batch->mounted_count -= $backLog->count;
                $batch->save();

                // 记录出入库日志
                $log = BulkWarehouseOutboundLogBuilder::getInstance();
                $log->setStorageArea($batch->storage_area ?? 'stack');
                $log->setWarehousesStorageCommodity($batch);
                $log->setContainerId($backLog->warehouses_storages_id); //储位的id 字段
                $log->setEvent(InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE);
                $log->setChangeMethod($changeMethod);
                $log->setBeforeQuantity($beforeQuantity);
                $log->setDeduceQuantity($backLog->count);
                $log->setRemark($remark);
                $maxCount = $batch->container->maxcount ?: 0;
                $log->setBeforeMaxCount($maxCount);
                $log->setAfterMaxCount($maxCount);
                $log->setCommodity($commodity);
                $log->setMeta($meta);
                if ($backLog->source == WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER) {
                    $bulkOrder = BulkOutboundOrder::find($backLog->source_id);
                    $log->setOrderId($backLog->source_id);
                    $log->setOrderNo($bulkOrder->orderId);
                    $log->setOrderType($bulkOrder->order_type);
                }

                $log->newSaveLog();

                // 释放储位的同时，释放储位箱子
                $batch->tryRelease();
                $batch->box->tryRelease();
                $batch->container->tryRelease();


                Helper::writeLog('debug', $batch);
                Helper::writeLog('debug', $batch->box);
                Helper::writeLog('debug', $batch->container);

                // 写 储位的 出入库日志
//                $remainNeedCount -= $backLog->count;

                // 更新 total_mounted_count
                $batch->commodity->deduceWarehouseMountedCount($backLog->count, $warehouseId);

                $beforeQuantity -= $backLog->count;
            }
        });

        return true;
    }

}
