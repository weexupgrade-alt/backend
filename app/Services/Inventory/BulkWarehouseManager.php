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
use App\Services\Inventory\Logger\BulkWarehouseInventoryLogger;
use App\Services\Inventory\Logger\BulkWarehouseOutboundLogBuilder;
use App\Services\Inventory\Logger\BulkWarehousePutAwayLogBuilder;
use App\Services\Inventory\Logger\BulkWarehouseStorageOutboundLogBuilder;
use App\Services\Inventory\Logger\WarehouseOutboundLogBuilder;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Services\Lock\SimpleRoughLock;
use App\Services\Notify\Feishu;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class BulkWarehouseManager
{
//    public $changedCount = [];
//    public $changedStorages = [];
//
//    protected BulkWarehouseInventoryBuilder $logBuilder;


//    public function setLogBuilder($logBuilder)
//    {
//        $this->logBuilder = $logBuilder;
//    }

    // 转运相关库存上架
    public function transportPutAway($warehouseBox, $warehouseId, $changeMethod, $remark = null, $putOnAt = null, $sourceId = null, $containerId = null, $storageArea = null, $storageBatch = null, $now = null, $containerType = null, $isFull = null, $isTruck = null, $trackingNo = null)
    {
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
            if (is_bool($isFull)) {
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
                    $log->setBeforeMaxCount($beforeMaxCount);
                    $log->setAfterMaxCount($afterMaxCount);
                    $log->setContainerType($containerType);
                    $log->setEvent('bulk-commodity-storage-change');
                    $log->setCommodity($commodity);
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
            $log->setBeforeMaxCount($beforeMaxCount);
            $log->setAfterMaxCount($afterMaxCount);
            $log->setContainerType($containerType);
            $log->setEvent('bulk-commodity-storage-change');
            $log->setCommodity($commodity);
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

    // 库存上架
    public function oldPutAway()
    {
        $saved = true;

//        \DB::transaction(function () use (&$saved) {
//            // 储位变更
//            // 大宗/退仓 储位/Box/BoxItems的占用
//            $changed = BulkWarehouseStorage::putAway($this->bulkWarehouseBox);
//            $this->changedStorages = array_merge($this->changedStorages, [$changed]);
//
//            //构造日志
//            $this->logBuilder->setChangedStorages($this->changedStorages);
//
//            $warehouseId = $this->bulkWarehouseBox->warehouseId();
//
//            // 库存数变更
//            // 大宗产品warehouse total mounted count数增减
//            foreach ($this->bulkWarehouseBox->items() as $boxItem) {
//                $count = $boxItem['count'];
//                /** @var BulkCommodity $commodity */
//                $commodity = BulkCommodity::find($boxItem['commodity_id']);
//                list($beforeCount, $afterCount) = $commodity->addWarehouseMountedCount($count, $warehouseId);
//
//                $this->changedCount[] = [
//                    'commodity' => $commodity,
//                    'warehouseId' => $warehouseId,
//                    'beforeCount' => $beforeCount,
//                    'afterCount' => $afterCount,
//                    'type' => InventoryLog::METHOD_PUTAWAY,
//                    'count' => $count,
//                ];
//
//                $log = new BulkWarehouseInventoryLogger();
//                $log->setBulkCommodity($commodity);
//                $log->setWarehouseId($warehouseId);
//                $log->setBeforeQuantity($beforeCount);
//                $log->setAddQuantity($count);
//                $this->logBuilder->setChangedLog($log);
//
//                $saved = $saved && true;
//            };
//        });

        return $saved;
    }

    // 库存扣减
    public function outbound()
    {
        // $saved = true;

        // \DB::transaction(function () use (&$saved) {
        //     $warehouseId = $this->bulkWarehouseBox->warehouseId();
        //     $isTransport = $this->bulkWarehouseBox->isTransport();

        //     foreach ($this->bulkWarehouseBox->items() as $boxItem) {
        //         $deduceCount = $boxItem['count'];
        //         $commodity = BulkCommodity::find($boxItem['commodity_id']);

        //         // 储位数变更
        //         $warehouseMountedCount = $commodity->warehouseMountedCountRealTime($warehouseId);

        //         // 需要扣减的库存数和实际储位中的库存数 不够就报错
        //         if ($deduceCount > $warehouseMountedCount) {
        //             throw new InventoryException(__('exceptions.out-of-stock', ['SKU' => $commodity->SKU, 'needCount' => $deduceCount, 'totalCount' => $warehouseMountedCount]));
        //         }
        //         $beforeCount = $warehouseMountedCount;

        //         // 转运订单只能从关联的「头程箱子」对应的「储位箱子」中取货
        //         $entryBoxIds = $this->bulkWarehouseBox->getMeta('entryBoxIds');
        //         $changed = BulkWarehouseStorage::outbound($commodity->id, $warehouseId, $deduceCount, $isTransport, $entryBoxIds, $this->bulkWarehouseBox->getContainerId(), $this->bulkWarehouseBox->sourceFrom(), $this->bulkWarehouseBox->getBoxId());
        //         $this->changedStorages = array_merge($this->changedStorages, $changed);
        //         //构造日志
        //         $this->logBuilder->setChangedStorages($this->changedStorages);
        //         // 扣减仓库统计库存数
        //         \App\Helper::WriteLog('zipto_sales', "[BulkStorage] " . $boxItem['commodity_id'] . ": " . $beforeCount . " (" . $warehouseId . ")");
        //         $commodity->deduceWarehouseMountedCount($deduceCount, $warehouseId);

        //         $this->changedCount[] = [
        //             'commodity' => $commodity,
        //             'warehouseId' => $warehouseId,
        //             'beforeCount' => $beforeCount,
        //             'afterCount' => $beforeCount - $deduceCount,
        //             'type' => InventoryLog::METHOD_OUTBOUND,
        //             'count' => $deduceCount,
        //         ];

        //         $log = new BulkWarehouseInventoryLogger();
        //         $log->setBulkCommodity($commodity);
        //         $log->setWarehouseId($warehouseId);
        //         $log->setBeforeQuantity($beforeCount);
        //         $log->setDeduceQuantity($deduceCount);
        //         $this->logBuilder->setChangedLog($log);

        //         $saved = $saved && true;
        //     }
        // });

        // return $saved;
    }

    /**
     * 储位3.0中，按照下架方案来出库
     * 等同于 WarehouseManager::outbound 函数
     * 之所以新起一个函数，是因为转运出库，还需要按照原先的逻辑出库
     * @whj-notice 需要考虑 需要确认 出入库日志
     */
    public function outbundByBacklog($commodityId, $warehouseId, $needCount, $changeMethod, $sourceId, $sourceType, $remark = null)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        /** @var BulkCommodity|null $commodity */
        $commodity = BulkCommodity::find($commodityId);

        if (!$commodity) {
            throw new InventoryException('找不到产品' . $commodityId);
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

        \DB::transaction(function () use ($needCount, $sortingCount, $warehouseId, $commodity, $backLogs, $changeMethod, $remark) {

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

            $remainNeedCount = $needCount;
            foreach ($backLogs as $backLog) {
                // 修改下架方案状态
                $backLog->status = WarehousesStorageCommoditiesBacklog::STATUS_CONFIRM;
                $backLog->save();
                Helper::writeLog('backlog', 'current backLog: ');
                Helper::writeLog('backlog', $backLog);

                // 批次扣减库存，及释放储位
                $batch = $backLog->batch;
                Helper::writeLog('backlog', 'current batch: ');
                Helper::writeLog('backlog', $batch);
                $batch->mounted_count -= $backLog->count;
                $batch->save();

                // 记录出入库日志
                $log = BulkWarehouseOutboundLogBuilder::getInstance();
                $log->setStorageArea($batch->storage_area);
                $log->setWarehousesStorageCommodity($batch);
                $log->setEvent(InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE);
                $log->setChangeMethod($changeMethod);
                $log->setBeforeQuantity($beforeQuantity);
                $log->setDeduceQuantity($backLog->count);
                $log->setRemark($remark);
                $maxcount = $batch->container->maxcount ?: 0;
                $log->setBeforeMaxCount($maxcount);
                $log->setAfterMaxCount($maxcount);
                $log->setCommodity($commodity);
                if ($backLog->source == WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER) {
                    $bulkOrder = BulkOutboundOrder::find($backLog->source_id);
                    $log->setOrderId($backLog->source_id);
                    $log->setOrderNo($bulkOrder->orderId);
                    $log->setOrderType($bulkOrder->type);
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
                $remainNeedCount -= $backLog->count;
                $logBuilder = new BulkWarehouseStorageOutboundLogBuilder();
                $logBuilder->setWarehouseId($warehouseId);
                $logBuilder->setRemainNeedCount($remainNeedCount);
                $logBuilder->saveLog($batch);

                // 更新 total_mounted_count
                $batch->commodity->deduceWarehouseMountedCount($backLog->count, $warehouseId);

                $beforeQuantity -= $backLog->count;
            }
        });

        return true;
    }


    /**
     * 退仓储位删除, 传入一个box，清空里面的库存
     */
    public function boxDelete($box)
    {
        $container = $box->container;
        foreach ($box->items as $item) {
            $beforeQuantity = $item->commodity->warehouseMountedCountRealTime($item->warehouse_id);

            if (!$item->warehouse_id) { // 避免转运批次，没有填充warehouse_id，而报错。 暂时过度方案，可能有更好解法
                $item->warehouse_id = $container->warehouse_id;
                $item->save();
            }

            // 记录出入库日志
            $log = BulkWarehouseOutboundLogBuilder::getInstance();
            $log->setStorageArea($item->storage_area ?? 'stack');
            $log->setWarehousesStorageCommodity($item);
            $log->setEvent(InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE);
            $log->setChangeMethod(InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE);
            $log->setBeforeQuantity($beforeQuantity);
            $log->setDeduceQuantity($item->mounted_count);
            $log->setRemark('退仓储位删除');
            $beforeMaxCount = $container->maxcount === null ? 0 : $item->container->maxcount;
            $log->setCommodity($item->commodity);
            $log->setBeforeMaxCount($beforeMaxCount);
            $log->setAfterMaxCount($beforeMaxCount);
            $log->newSaveLog();

            // 储位变动日志
            $logBuilder = new BulkWarehouseStorageOutboundLogBuilder();
            $logBuilder->setWarehouseId($container->warehouse_id);
            $logBuilder->setRemainNeedCount(0);
            $logBuilder->saveLog($item);

            $item->commodity->deduceWarehouseMountedCount($item->mounted_count, $item->warehouse_id);
            $item->mounted_count = 0;
            $item->save();

            // 理论上说， 不会出现 最老批次 大于 当前批次的情况。 这意为着当前批次已经被锁定了，那实际上是不能被删除的，在控制器里面有校验。 这里再抛出一下异常
            if ($container->take_batch_time > $item->put_on_at) {
                Helper::writeLog('return-plan-delete', $container);
                Helper::writeLog('return-plan-delete', $item);
                throw new LogicException("最老批次大于当前批次, 储位的最老批次为：{$container->take_batch_time}, 当前批次为：{$item->put_on_at}");
            } elseif ($container->take_batch_time == $item->put_on_at) {
                $nextBatch = WarehousesStorageCommoditiesBacklog::getNextBatch($container, $item);
                $container->take_batch_time = $nextBatch ? $nextBatch->put_on_at : null;
                $container->take_batch_id = $nextBatch ? $nextBatch->id : null;
                $container->save();
            } elseif ($container->take_batch_time < $item->put_on_at) {
                // 意味着删除该批次，不会影响到最老批次，不用处理
            }
        }
        $box->tryRelease();
        $container->tryRelease();

        return true;
    }

    /**
     * 储位3.0 转运库存减扣
    */
    public function transportOutbound($commodityId, $warehouseId, $needCount, $changeMethod, $sourceId, $entryBoxIds, $remark = null)
    {
        $saved = true;
        $isTransport = true;

        /** @var BulkOutboundOrder $order */
        $order = BulkOutboundOrder::find($sourceId);

        /** @var BulkCommodity $commodity */
        $commodity = BulkCommodity::find($commodityId);

        // 储位数变更
        $warehouseMountedCount = $commodity->warehouseMountedCountRealTime($warehouseId);

        // 需要扣减的库存数和实际储位中的库存数 不够就报错
        if ($needCount > $warehouseMountedCount) {
            throw new InventoryException(__('exceptions.out-of-stock', ['SKU' => $commodity->SKU, 'needCount' => $needCount, 'totalCount' => $warehouseMountedCount]));
        }

        $beforeCount = $warehouseMountedCount;

        // 转运订单只能从关联的「头程箱子」对应的「储位箱子」中取货
        $items = BulkWarehouseStorage::getOrderedContainers($commodityId, $warehouseId, $isTransport, $entryBoxIds);
        if ($items->isEmpty()) {
            $message = "订单 {$sourceId}, {$order->orderId} 没有查询到对应的头程箱子";
            Helper::writeLog('backlog', $message);
            Feishu::sendNotifyText($message, Feishu::LEVEL_ERROR);
            throw new InventoryException($message);
        }

        $mountedTotalCount = 0;
        foreach ($items as $item) {
            $mountedTotalCount += $item->mounted_count;
        }

        if ($needCount > $mountedTotalCount) {
            throw new InventoryException(__('exceptions.out-of-stock', ['SKU' => $commodity->SKU, 'needCount' => $needCount, 'totalCount' => $mountedTotalCount]));
        }

        DB::transaction(function () use ($order, $needCount, $warehouseId, $commodity, $beforeCount, $items, $changeMethod, $remark) {
            $remainNeedCount = $needCount;
            foreach ($items as $item) {
                $logBuilder = new BulkWarehouseStorageOutboundLogBuilder();
                $logBuilder->setWarehouseId($warehouseId);
                $logBuilder->setRemainNeedCount($remainNeedCount);
                $logBuilder->saveLog($item);

                // 该位置扣完之后还缺多少
                $itemRemainCount = $item->mounted_count - $remainNeedCount;

                $box = $item->box;

                /** @var BulkWarehouseStorage $container */
                $container = BulkWarehouseStorage::query()
                    ->where('container_id', $item->container_id)
                    ->where('warehouse_id', $warehouseId)
                    ->first();

                // 满足扣减条件
                $beforeMaxCount = $container->maxcount !== null ? $container->maxcount : 0;
                if ($itemRemainCount >= 0) {
                    $item->mounted_count -= $remainNeedCount;
                    $item->save();

                    // 尝试释放tracking和container
                    if ($itemRemainCount == 0) {
                        $box->tryRelease();
                    }
                    $container->tryRelease();

                    // 记录出入库日志
                    $log = BulkWarehouseOutboundLogBuilder::getInstance();
                    $log->setStorageArea($item->storage_area);
                    $log->setWarehousesStorageCommodity($item);
                    $log->setEvent(InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE);
                    $log->setChangeMethod($changeMethod);
                    $log->setBeforeQuantity($beforeCount);
                    $log->setDeduceQuantity($remainNeedCount);
                    $log->setRemark($remark);
                    $log->setBeforeMaxCount($beforeMaxCount);
                    $log->setAfterMaxCount($beforeMaxCount);
                    $log->setCommodity($commodity);
                    $log->setOrderId($order->id);
                    $log->setOrderNo($order->orderId);
                    $log->setOrderType($order->type);
                    $log->newSaveLog();

                    break;
                } else {
                    $realDeduceCount = $remainNeedCount - -$itemRemainCount;
                    $remainNeedCount = -$itemRemainCount;

                    // 扣完当前位置
                    $item->mounted_count = 0;
                    $item->save();

                    // 尝试释放tracking和container
                    $box->tryRelease();
                    $container->tryRelease();

                    // 记录出入库日志
                    $log = BulkWarehouseOutboundLogBuilder::getInstance();
                    $log->setStorageArea($item->storage_area);
                    $log->setWarehousesStorageCommodity($item);
                    $log->setEvent(InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE);
                    $log->setChangeMethod($changeMethod);
                    $log->setBeforeQuantity($beforeCount);
                    $log->setDeduceQuantity($realDeduceCount);
                    $log->setRemark($remark);
                    $log->setBeforeMaxCount($beforeMaxCount);
                    $log->setAfterMaxCount($beforeMaxCount);
                    $log->setCommodity($commodity);
                    $log->setOrderId($order->id);
                    $log->setOrderNo($order->orderId);
                    $log->setOrderType($order->type);
                    $log->newSaveLog();

                    $beforeCount -= $realDeduceCount;
                    continue;
                }
            }

            // 更新 total_mounted_count
            $commodity->deduceWarehouseMountedCount($needCount, $warehouseId);
        });

        return $saved;
    }
}
