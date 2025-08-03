<?php

namespace App\Services\Business\Inventory;

use App\Commodity;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InventoryLog;
use App\MessageHelper;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\OutboundOrder;
use App\PutawayWarehouseCommodityBatch;
use App\Services\Business\Inventory\Logger\WarehouseOutboundLogBuilder;
use App\Services\Business\Inventory\Logger\WarehousePutAwayLogBuilder;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use App\WarehouseStorage;
use App\WarehouseStorageHistory;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class WarehouseManager
{
    // 转运相关库存上架
    public function transportPutAway($warehouseBox, $warehouseId, $changeMethod, $remark = null, $putOnAt = null, $sourceId = null, $containerId = null, $storageArea = null, $storageBatch = null, $now = null, $containerType = null, $isFull = null, $isTruck = null, $trackingNo = null)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
        $maxCount = 0;
        /**
         * 转运上架 这里分为几步，
         * 1. 首先根据传入的储位进行占据或者继续上架
         * 2. 循环箱子数据 创建箱子相关数据内容
         * 3. 循环箱子内物品数据，进行物品相关的库存变更以及上架
         * 4. 处理上架的一些其他项 比如出入库日志，一些锁定等
         */
        $container = \DB::transaction(function () use ($warehouseBox, $warehouseId, $putOnAt, $changeMethod, $remark, $sourceId, $containerId, $storageArea, $storageBatch, $now, $containerType, $isTruck, $trackingNo, &$maxCount, $isFull) {
            // 替换下变量名，更容易理解。
            $source = $changeMethod;
            /**
             * 查找到上架储位信息， 转运这里是要上一大批商品的， 所以这里商品id传递 0
             * 这里传递 count 并不是最终上架的 count，所以先传入一个站位
             */
            list($container, $isNewStorage) = WarehouseStorage::tryHold(0, $warehouseId, 1, $containerId, $storageArea, $containerType, true, $storageBatch->user_id);
            // 处理是否放满的逻辑
            if (is_bool($isFull)) {
                $container->is_full = $isFull;
                $container->save();
            }
            // 如果是首次上架，紧接着就创建储位占据历史
            if ($isNewStorage) {
                // 储位占据历史 需要根据来源来进行一些判断处理
                // 退仓、和转运的储位费，在这里就先登记免租期。其它的靠其它逻辑控制。
                $transportTypes = [WarehouseStorage::TYPE_TRANSPORT_BOX, WarehouseStorage::TYPE_TRANSPORT_TRUCK];
                if (
                    $source === WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY
                    || (in_array($source, [WarehouseStorage::SOURCE_WAREHOUSE_ENTRY, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY]) && in_array($container->type, $transportTypes))
                ) {
                    $nextPaidAt = Carbon::now()->startOfHour()->addDays(WarehouseStorageHistory::FREE_DAYS);
                } else {
                    $nextPaidAt = $now;
                }
                $container->histories()->create([
                    'user_id' => $storageBatch->user_id,
                    'type' => $isTruck ? WarehouseStorage::TYPE_TRANSPORT_TRUCK : WarehouseStorage::TYPE_TRANSPORT_BOX,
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
                    $lock = Commodity::banByConcurrency($commodityId, $warehouseId, 'putAway');
                    // 拿取一些商品信息
                    $commodity = Commodity::query()->where('id', $boxItem->commodity_id)->firstOrFail();
                    $commodityWarehouse = $commodity->commodityWarehouse($warehouseId, true);
                    $beforeQuantity = $commodityWarehouse->total_mounted_count;
                    $beforeMaxCount = $container->maxcount !== null ? $container->maxcount : 0;
                    $afterMaxCount = 0;

                    // 占据储位之前，创建批次记录
                    PutawayWarehouseCommodityBatch::tryGenerate($storageBatch, $commodityId);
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
                    $log = WarehousePutAwayLogBuilder::getInstance();
                    $log->setStorageArea($storageArea);
                    $log->setWarehousesStorageCommodity($storageCommodity);
                    $log->setChangeMethod($changeMethod);
                    $log->setBeforeQuantity($beforeQuantity);
                    $log->setAddQuantity($count);
                    $log->setRemark($remark);
                    $log->setBeforeMaxCount($beforeMaxCount ?? 0);
                    $log->setAfterMaxCount($afterMaxCount);
                    $log->setContainerType($containerType);
                    $log->setEvent(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE);
                    $log->setContainerId($container->id);
                    $log->setMeta([]);
                    $log->saveLog();

                    $storageCommodity->remark = $remark;
                    $storageCommodity->source_id = $sourceId;
                    $storageCommodity->save();

                    // 更新 total_mounted_count
                    $commodity->addWarehouseMountedCount($count, $warehouseId);

                    // 在这一步接触锁定
                    Commodity::releaseLock($lock, $commodityId, 'putAway');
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

    // 库存上架
    public function putAway($commodityId, $warehouseId, $count, $changeMethod, $remark = null, $putOnAt = null, $sourceId = null, $containerId = null, $storageArea = null, $maxcount = 0, $storageBatch = null, $now = null, $containerType = null)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        $lock = Commodity::banByConcurrency($commodityId, $warehouseId, 'putAway');

        $container = \DB::transaction(function () use ($commodityId, $warehouseId, $putOnAt, $count, $changeMethod, $remark, $sourceId, $containerId, $storageArea, $maxcount, $storageBatch, $now, $containerType) {
            // 替换下变量名，更容易理解。
            $source = $changeMethod;
            // 占据储位之前，创建批次记录
            PutawayWarehouseCommodityBatch::tryGenerate($storageBatch, $commodityId);

            // 查找到上架储位信息
            /** @var WarehouseStorage|null $container */
            list($container, $isNewStorage) = WarehouseStorage::tryHold($commodityId, $warehouseId, $count, $containerId, $storageArea, $containerType, false, $storageBatch->user_id);

            // 是否要填充下次扣费时间，现在只有退仓和转运需要填充这个下次扣费时间
            $isFillNextPaidAt = false;
            $nextPaidAt = $now;
            // 如果是首次上架，紧接着就创建储位占据历史
            if ($isNewStorage) {
                // 储位占据历史 需要根据来源来进行一些判断处理
                // 退仓、和转运的储位费，在这里就先登记免租期。其它的靠其它逻辑控制。
                $transportTypes = [WarehouseStorage::TYPE_TRANSPORT_BOX, WarehouseStorage::TYPE_TRANSPORT_TRUCK];
                if (
                    $source === WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY
                    || (in_array($source, [WarehouseStorage::SOURCE_WAREHOUSE_ENTRY, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY]) && in_array($container->type, $transportTypes))
                ) {
                    $nextPaidAt = Carbon::now()->startOfHour()->addDays(WarehouseStorageHistory::FREE_DAYS);
                    $isFillNextPaidAt = true;
                } else {
                    $nextPaidAt = $now;
                }
                $container->histories()->create([
                    'user_id' => $storageBatch->user_id,
                    'type' => WarehouseStorage::TYPE_BOX,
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

            $commodity = Commodity::where('id', $commodityId)->firstOrFail();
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
            $log = WarehousePutAwayLogBuilder::getInstance();
            $log->setStorageArea($storageArea);
            $log->setWarehousesStorageCommodity($storageCommodity);
            $log->setChangeMethod($changeMethod);
            $log->setBeforeQuantity($beforeQuantity);
            $log->setAddQuantity($count);
            $log->setRemark($remark);
            $log->setBeforeMaxCount($beforeMaxCount ?: 0);
            $log->setAfterMaxCount($afterMaxCount);
            $log->setContainerType($containerType);
            $log->setEvent(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE);
            $log->setContainerId($container->id);
            $log->setMeta([]);
            $log->saveLog();

            $storageCommodity->remark = $remark;
            $storageCommodity->source_id = $sourceId;
            $storageCommodity->save();

            // 更新 total_mounted_count
            $commodity->addWarehouseMountedCount($count, $warehouseId);
            return $container;
        });

        Commodity::releaseLock($lock, $commodityId, 'putAway');

        return [
            'container_id' => $container->container_id,
            'attempt_count' => $count,
            'fitting_count' => $count,
        ];
    }

    // 库存扣减
    public function outbound($commodityId, $warehouseId, $needCount, $changeMethod, $sourceId, $sourceType, $remark = null, $meta = [])
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        /** @var Commodity|null $commodity */
        $commodity = Commodity::find($commodityId);

        if (!$commodity) {
            throw new InventoryException(Helper::trans('warehouse-manager.outbound.product-not-found', ['commodity-id' => $commodityId]));
        }

        // 临时兼容，后面需要统一订单的 两种 source_type
        $inSourceType = [$sourceType];
        if (in_array($sourceType, [WarehouseStorageCommodityBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER, WarehouseStorageCommodityBacklog::SOURCE_ORDER])) {
            $inSourceType = [WarehouseStorageCommodityBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER, WarehouseStorageCommodityBacklog::SOURCE_ORDER];
        }

        Helper::writeLog('backlog', 'outbound: ' . $commodityId . ' '
            . $warehouseId . ' ' . $needCount . ' ' . $changeMethod . ' ' . $sourceId);
        // 找出下架方案
        $backLogs = WarehouseStorageCommodityBacklog::query()
            ->with(['batch', 'batch.commodity', 'container'])
            ->whereIn('source', $inSourceType)
            ->where([
                'commodity_id' => $commodityId,
                'warehouse_id' => $warehouseId,
                'source_id' => $sourceId,
                'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            ])
            ->get();
        // 根据查询出来的batch（储位箱子物品表），去批量查询储位
        // 这一步主要是为了 下架方案超大批量的情况下，减少查询次数
        $storages = WarehouseStorage::query()
            ->whereIn('container_id', $backLogs->pluck('container_id')->unique()->toArray())
            ->where('warehouse_id', $warehouseId)
            ->get()
            ->groupBy('container_id');

        Helper::writeLog('backlog', $backLogs->map(function ($b) {
            return $b->getAttributes();
        }));
        /** @var OutboundOrder|null $order **/
        $order = OutboundOrder::find($sourceId);
        if ($backLogs->isEmpty()) {
            $message = Helper::trans('warehouse-manager.outbound.no-picking-plan-for-task', ['source-id' => $sourceId, 'source-type' => $sourceType]);
            if ($sourceType == WarehouseStorageCommodityBacklog::SOURCE_ORDER) {
                $message = Helper::trans('warehouse-manager.outbound.no-picking-plan-for-order', ['source-id' => $sourceId, 'order-id' => $order->orderId]);
            }
            Helper::writeLog('backlog', $message);
            Feishu::sendNotifyText($message, Feishu::LEVEL_ERROR);
            throw new InventoryException($message);
        }

        $sortingCount = $commodity->sortingCountByWarehouse($warehouseId);

        \DB::transaction(function () use ($meta, $needCount, $sortingCount, $warehouseId, $commodity, $backLogs, $changeMethod, $remark, $storages, $sourceId, $sourceType, $order) {
            if (
                in_array($sourceType, [
                    WarehouseStorageTask::SOURCE_BULK_SCATTERED_PUT_AWAY,
                    WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
                ])
            ) {
                // 这里主要查看是否是预处理零星下架，如果是的话，则需要去处理一些数据
                // 拿取对应任务
                $task = WarehouseStorageTask::query()->find($sourceId);
                if ($task->source_type == WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY) {
                    $log = $task->log ?? null;
                    if ($log) {
                        // 查看对应数据，是否属于预处理零星下架
                        $logMeta = $log->meta;
                        $isPreprocess = $logMeta['is_preprocess'] ?? false;
                        if ($isPreprocess) {
                            // 拿取对应数据
                            $entryId = $logMeta['entry_id'] ?? null;
                            $boxId = $logMeta['box_id'] ?? null;

                            // 如果是预处理上架 则需要修改头程已经上架的数量，以及将对应上架数量填入头程的箱子中
                            $inbound = InboundOrder::query()->where('entryId', $entryId)->first();
                            if (!$inbound) {
                                throw new LogicException(
                                    Helper::trans('warehouse-manager.shelf-intbound-order-not-exists')
                                );
                            }
                            $box = $inbound->boxes()->where('boxId', $boxId)->first();
                            if (!$box) {
                                throw new LogicException(
                                    Helper::trans('warehouse-manager.shelf-intbound-order-box-not-exists')
                                );
                            }

                            // 头程已上架数量修改
                            $inbound->item_mounted_count -= $needCount;
                            $inbound->item_real_count -= $needCount;
                            $inbound->save();

                            // 产品是否在箱子内的判断已经在控制层做过判断了，此处直接查询到进行数据修改
                            $item = $box->items()->where('commodity_id', $commodity->id)->first();
                            $item->real_count -= $needCount;
                            $item->mounted_count -= $needCount;
                            $item->save();
                            // @codingStandardsIgnoreLine
                            $remark = '头程号：' . $entryId;
                        }
                    }
                }
            }

            $commodityWarehouse = $commodity->commodityWarehouse($warehouseId, true);
            $beforeQuantity = $commodityWarehouse->total_mounted_count;
            $availableCount = $beforeQuantity - $sortingCount;

            // 剩余库存数 = 当前储位可扣库存数 - 待扣减库存数
            $remainAvailableCount = $availableCount - $needCount;

            Helper::writeLog('backlog', "sortingCount: $sortingCount,
        availableCount: $availableCount, beforeQuantity: $beforeQuantity , remainAvailableCount: $remainAvailableCount");

            // 库存低于产品最低库存数
            if ($remainAvailableCount < $commodity->lower_than) {
                MessageHelper::createLowerThanStorageMessage($commodity->user_id, $commodity->SKU, $commodity->lower_than, $warehouseId);
            }

            // 根据下架方案拿取本次下架总共需要扣减的数量
            $backLogsSumCount = $backLogs->sum('count');

            foreach ($backLogs as $backLog) {
                // 修改下架方案状态
                $backLog->status = WarehouseStorageCommodityBacklog::STATUS_CONFIRM;
                $backLog->save();
                Helper::writeLog('backlog', 'current backLog: ');
                Helper::writeLog('backlog', $backLog);

                // 批次扣减库存，及释放储位
                $batch = $backLog->batch;
                Helper::writeLog('backlog', 'current batch: ');
                Helper::writeLog('backlog', $batch);
                $batch->mounted_count -= $backLog->count;
                // 释放储位箱子物品表
                if ($batch->mounted_count <= 0) {
                    $batch->released_at = Carbon::now();
                }

                $batch->save();
                //注意箱子在container->tryRelease()同时会释放掉箱子。所以此处不需要提前释放
                //因为流通区储位释放时如果是存在密集区储位则不会释放流通区的
                //$batch->box->tryRelease();

                // 将之前查询出来的储位信息，重新赋值给 箱子物品表
                $batch->container = $storages[$batch->container_id]
                    ->where('storage_area', $batch->storage_area)
                    ->first() ?? null;
                if (!$batch->container) {
                    throw new InventoryException(Helper::trans('warehouse-manager.outbound.storage-not-found', ['container-id' => $batch->container_id]));
                }
                $batch->container->tryRelease();

                $log = WarehouseOutboundLogBuilder::getInstance();
                $log->setStorageArea($batch->container->storage_area);
                $log->setWarehousesStorageCommodity($batch);
                $log->setContainerId($batch->container->id);
                $log->setEvent(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE);
                $log->setChangeMethod($changeMethod);
                $log->setBeforeQuantity($beforeQuantity);
                $log->setDeduceQuantity($backLog->count);
                $log->setRemark($remark);
                $log->setBeforeMaxCount($batch->container->maxcount);
                $log->setAfterMaxCount($batch->container->maxcount);
                $log->setOrderId(is_null($order) ? null : $order->id);
                $log->setOrderNo(is_null($order) ? null : $order->orderId);
                $log->setOrderType(is_null($order) ? null : $order->order_type);
                $log->setMeta($meta);
                $log->saveLog();

                $beforeQuantity -= $backLog->count;
            }
            // 批量更新 total_mounted_count
            $commodity->deduceWarehouseMountedCount($backLogsSumCount, $warehouseId);
        });

        return true;
    }

    public function boxDelete($box)
    {
        $container = $box->container;
        foreach ($box->items as $item) {
            // 如果已经没有库存了， 跳过
            if ($item->mounted_count == 0) {
                continue;
            }

            $beforeQuantity = $item->commodity->warehouseMountedCountRealTime($container->warehouse_id);

            if (!$item->warehouse_id) { // 避免转运批次，没有填充warehouse_id，而报错。 暂时过度方案，可能有更好解法
                $item->warehouse_id = $container->warehouse_id;
                $item->save();
            }

            // 记录出入库日志
            $log = WarehouseOutboundLogBuilder::getInstance();
            $log->setStorageArea($item->storage_area ?? 'stack');
            $log->setWarehousesStorageCommodity($item);
            $log->setContainerId($container->id);
            $log->setEvent(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE);
            $log->setChangeMethod(InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE);
            $log->setBeforeQuantity($beforeQuantity);
            $log->setDeduceQuantity($item->mounted_count);
            $log->setRemark("{$box->tracking_no}");
            $maxCount = $container->maxcount ?: 0;
            $log->setBeforeMaxCount($maxCount);
            $log->setAfterMaxCount($maxCount);
            $log->setMeta([]);
            $log->saveLog();

            $item->commodity->deduceWarehouseMountedCount($item->mounted_count, $item->warehouse_id);
            $item->mounted_count = 0;
            $item->save();

            // 理论上说， 不会出现 最老批次 大于 当前批次的情况。 这意为着当前批次已经被锁定了，那实际上是不能被删除的，在控制器里面有校验。 这里再抛出一下异常
            if ($container->take_batch_time > $item->put_on_at) {
                Helper::writeLog('return-plan-delete', $container);
                Helper::writeLog('return-plan-delete', $item);
                throw new LogicException(Helper::trans('warehouse-manager.box-delete.batch-time-conflict', [
                    'old-batch' => $container->take_batch_time,
                    'current-batch' => $item->put_on_at
                ]));
            } elseif ($container->take_batch_time == $item->put_on_at) {
                $nextBatch = WarehouseStorageCommodityBacklog::getNextBatch($container, $item);
                $container->take_batch_time = $nextBatch ? $nextBatch->put_on_at : null;
                $container->take_batch_id = $nextBatch ? $nextBatch->id : null;
                $container->save();
            } elseif ($container->take_batch_time < $item->put_on_at) {
                // 意味着删除该批次，不会影响到最老批次，不用处理
            }
        }
        $container->tryRelease();

        return true;
    }

    public function transportOutbound($commodityId, $warehouseId, $needCount, $changeMethod, $sourceId, $entryBoxIds, $remark = null)
    {
        $saved = true;
        $isTransport = true;

        /** @var OutboundOrder $order */
        $order = OutboundOrder::find($sourceId);

        /** @var Commodity $commodity */
        $commodity = Commodity::find($commodityId);

        // 储位数变更
        $warehouseMountedCount = $commodity->warehouseMountedCountRealTime($warehouseId);

        // 需要扣减的库存数和实际储位中的库存数 不够就报错
        if ($needCount > $warehouseMountedCount) {
            throw new InventoryException(Helper::trans('exceptions.out-of-stock', ['SKU' => $commodity->SKU, 'needCount' => $needCount, 'totalCount' => $warehouseMountedCount]));
        }

        $beforeCount = $warehouseMountedCount;

        // 转运订单只能从关联的「头程箱子」对应的「储位箱子」中取货
        $items = WarehouseStorage::getOrderedContainers($commodityId, $warehouseId, $isTransport, $entryBoxIds);
        if ($items->isEmpty()) {
            $message = Helper::trans('warehouse-manager.transport-outbound.no-head-box', ['source-id' => $sourceId, 'order-id' => $order->orderId]);
            Helper::writeLog('backlog', $message);
            Feishu::sendNotifyText($message, Feishu::LEVEL_ERROR);
            throw new InventoryException($message);
        }

        $mountedTotalCount = 0;
        foreach ($items as $item) {
            $mountedTotalCount += $item->mounted_count;
        }

        if ($needCount > $mountedTotalCount) {
            throw new InventoryException(Helper::trans('exceptions.out-of-stock', ['SKU' => $commodity->SKU, 'needCount' => $needCount, 'totalCount' => $mountedTotalCount]));
        }

        DB::transaction(function () use ($order, $needCount, $warehouseId, $commodity, $beforeCount, $items, $changeMethod, $remark) {
            $remainNeedCount = $needCount;
            foreach ($items as $item) {
                // 该位置扣完之后还缺多少
                $itemRemainCount = $item->mounted_count - $remainNeedCount;

                $box = $item->box;

                /** @var WarehouseStorage $container */
                $container = WarehouseStorage::query()
                    ->where('container_id', $item->container_id)
                    ->where('warehouse_id', $warehouseId)
                    ->where('is_transport', true)
                    ->first();

                // 转运订单 storageBoxItem 没有存储 storage_area,warehouse_id,container_id,user_id,在这里给补上，防止日志 build 失败
                $item->storage_area = $item->storage_area ?: $container->storage_area;
                $item->warehouse_id = $item->warehouse_id ?: $container->warehouse_id;
                $item->container_id = $item->container_id ?: $container->container_id;
                $item->user_id = $item->user_id ?: $container->user_id;

                // 满足扣减条件
                $maxCount = $container->maxcount ?: 0;
                if ($itemRemainCount >= 0) {
                    $item->mounted_count -= $remainNeedCount;
                    $item->save();

                    // 尝试释放tracking和container
                    if ($itemRemainCount == 0) {
                        $box->tryRelease();
                    }
                    $container->tryRelease();

                    // 记录出入库日志
                    $log = WarehouseOutboundLogBuilder::getInstance();
                    $log->setStorageArea($item->storage_area ?? 'stack');
                    $log->setWarehousesStorageCommodity($item);
                    $log->setContainerId($container->id); //储位的id 字段
                    $log->setEvent(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE);
                    $log->setChangeMethod($changeMethod);
                    $log->setBeforeQuantity($beforeCount);
                    $log->setDeduceQuantity($remainNeedCount);
                    $log->setRemark($remark);
                    $log->setBeforeMaxCount($maxCount);
                    $log->setAfterMaxCount($maxCount);
                    $log->setOrderId($order->id);
                    $log->setOrderNo($order->orderId);
                    $log->setOrderType($order->order_type);
                    $log->setMeta([]);
                    $log->saveLog();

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
                    $log = WarehouseOutboundLogBuilder::getInstance();
                    $log->setStorageArea($item->storage_area);
                    $log->setWarehousesStorageCommodity($item);
                    $log->setContainerId($container->id);
                    $log->setEvent(InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE);
                    $log->setChangeMethod($changeMethod);
                    $log->setBeforeQuantity($beforeCount);
                    $log->setDeduceQuantity($realDeduceCount);
                    $log->setRemark($remark);
                    $log->setBeforeMaxCount($maxCount);
                    $log->setAfterMaxCount($maxCount);
                    $log->setOrderId($order->id);
                    $log->setOrderNo($order->orderId);
                    $log->setOrderType($order->order_type);
                    $log->setMeta([]);
                    $log->saveLog();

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
