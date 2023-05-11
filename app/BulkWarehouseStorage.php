<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Observers\UserDisableObserver;
use App\Services\BusinessEvents\BusinessEventsContainer;
use App\Services\Inventory\Logger\BulkScatteredPutAwayLogBuilder;
use App\Services\Inventory\Logger\BulkWarehouseInventoryLogger;
use App\Services\Inventory\Logger\BulkWarehouseStorageOutboundLogBuilder;
use App\Services\Lock\SimpleRoughLock;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use LogicException;
use OwenIt\Auditing\Contracts\Auditable;

class BulkWarehouseStorage extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    private $changedStorages = [];

    // 装箱批次
    public const TYPE_BOX = 'box';
    // 卡车批次
    public const TYPE_TRUCK = 'truck';
    // 整装箱转运批次
    public const TYPE_TRANSPORT_BOX = 'transport_box';
    // 整卡车转运批次
    public const TYPE_TRANSPORT_TRUCK = 'transport_truck';

    // 退仓计划占用储位
    public const SOURCE_RETURN_PLAN_ENTRY = 'return_plan_entry';
    // 大宗头程上架占用储位
    public const SOURCE_WAREHOUSE_ENTRY = 'bulk_warehouse_entry';
    // 小包转大宗占用储位
    public const SOURCE_FROM_COMMODITY = 'from_commodity';
    // 零星上架
    public const SOURCE_SCATTERED_PUT_AWAY = 'scattered-put-away';

    // 来源决定出库顺序
    // 小转大，大宗头程，退仓扫描，零星上架，卡车批次
    public static function outboundOrderBySource()
    {
        return [
            static::SOURCE_FROM_COMMODITY,
            static::SOURCE_WAREHOUSE_ENTRY,
            static::SOURCE_RETURN_PLAN_ENTRY,
            static::SOURCE_SCATTERED_PUT_AWAY,
        ];
    }

    public function logs()
    {
        return $this->morphMany(ModelLog::class, 'logable');
    }

    public function bulkWarehouseLogs()
    {
        return $this->morphMany(BulkWarehouseInventoryLog::class, 'logable');
    }

    public function boxes()
    {
        return $this->hasMany(ReturnPlanEntryBox::class, 'container_id', 'container_id');
    }

    public function storageBoxes()
    {
        return $this->hasMany(BulkStorageBox::class, 'container_id', 'id');
    }

    public function histories()
    {
        return $this->hasMany(BulkStorageHistory::class, 'container_id', 'id');
    }

    public function currentHistory()
    {
        $histories = $this->histories()->whereNull('released_at')->get();

        if (count($histories) == 0) {
            \App\Services\Notify\Feishu::sendNotifyText('[' . $this->id . ']找不到该储位历史记录');
            throw new InventoryException('[' . $this->id . ']找不到该储位历史记录');
        }

        if (count($histories) > 1) {
            \App\Services\Notify\Feishu::sendNotifyText('[' . $this->id . ']未释放的储位历史记录不止1条');
            throw new InventoryException('[' . $this->id . ']未释放的储位历史记录不止1条');
        }

        return array_first($histories);
    }

    // 尝试释放储位
    public function tryRelease()
    {
        if ($this->storageBoxes()->count() > 0) {
            return;
        }

        if ($this->currentHistory()->user_id != $this->user_id) {
            throw new InventoryException('[' . $this->currentHistory()->id . ']储位历史记录当前占用用户与储位占用用户不一致');
        }

        // 释放储位
        $this->user_id = null;
        $this->source = null;
        $this->save();

        // 保存储位占用历史
        $this->currentHistory()->update([
            'released_at' => Carbon::now(),
        ]);

        //记录释放储位信息待复检请求使用
        $data = [
            'id' => $this->id,
        ];
        BusinessEventsContainer::addBulkReleases($data);

        //通知dispatch service释放储位
        $service = app('dispatch_service');
        $service->bulkStorageTouch($this->id, $this->warehouse_id, $this->container_id);
    }

    // 尝试占用储位
    public function tryHold($userId, $source)
    {
        // 进行必要性检查，有错就抛错; 如果已经同样的占用了，就return，不需要再做占用操作
        if ($this->user_id && $this->user_id != $userId) {
            throw new InventoryException('储位当前占用用户与储位占用用户不一致');
        }

        if ($this->source && $this->source != $source) {
            throw new InventoryException('储位当前占用来源与储位占用来源不一致');
        }

        if ($this->user_id == $userId) {
            return;
        }

        //通知dispatch service占用储位
        $service = app('dispatch_service');
        $service->bulkStorageHold($this->warehouse_id, $this->type, $this->container_id, $userId);
        //记录占用储位信息待复检请求使用
        $data = [
            'id' => $this->id,
        ];
        BusinessEventsContainer::addBulkHold($data);

        // 保存储位
        $this->user_id = $userId;
        $this->source = $source;
        $this->save();

        $now = Carbon::now();
        // 退仓、和转运的储位费，在这里就先登记免租期。其它的靠其它逻辑控制。
        $transportTypes = [BulkWarehouseStorage::TYPE_TRANSPORT_BOX, BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK];
        if (
            $source === static::SOURCE_RETURN_PLAN_ENTRY
            || ($source === static::SOURCE_WAREHOUSE_ENTRY && in_array($this->type, $transportTypes))
        ) {
            $nextPaidAt = Carbon::now()->startOfHour()->addDays(BulkStorageHistory::FREE_DAYS);
        } else {
            $nextPaidAt = Carbon::now();
        }

        // 保存储位占用历史
        $this->histories()->create([
            'user_id' => $userId,
            'type' => $this->type,
            'source' => $source,
            'held_at' => $now,
            // 最后扣费时间 null
            'last_paid_at' => null,
            // 下次扣费时间 当前时间（精确到小时）加上免租期
            'next_paid_at' => $nextPaidAt
        ]);
    }

    public static function getOrderedContainers($commodityId, $warehouseId, $isTransport = '-', $entryBoxIds = null, $pickBefore = null, $useOtherAttributeName = false, $ignoreMountedEmpty = false)
    {
        $items = collect([]);

        if ($isTransport === '-') {
            $boxType = [BulkWarehouseStorage::TYPE_TRANSPORT_BOX, BulkWarehouseStorage::TYPE_BOX];
            $truckType = [BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK, BulkWarehouseStorage::TYPE_TRUCK];
        } else {
            $boxType = [$isTransport ? BulkWarehouseStorage::TYPE_TRANSPORT_BOX : BulkWarehouseStorage::TYPE_BOX];
            $truckType = [$isTransport ? BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK : BulkWarehouseStorage::TYPE_TRUCK];
        }

        $sources = BulkWarehouseStorage::outboundOrderBySource();
        $selectSpecific1 = $useOtherAttributeName ? 'bulk_warehouse_storages.container_id as storage_container_id' : 'bulk_warehouse_storages.container_id';
        $query = BulkStorageBoxItem::query()
            ->join('bulk_storage_boxes', 'bulk_storage_box_items.box_id', '=', 'bulk_storage_boxes.id')
            ->join('bulk_warehouse_storages', 'bulk_storage_boxes.container_id', '=', 'bulk_warehouse_storages.id')
            ->select('bulk_storage_box_items.*', $selectSpecific1, 'bulk_warehouse_storages.source', 'bulk_storage_boxes.tracking_no as box_tracking_no')
            ->where('bulk_warehouse_storages.warehouse_id', $warehouseId)
            ->where('commodity_id', $commodityId)
            ->orderBy('bulk_warehouse_storages.numeric_container_id', 'asc');

        if ($ignoreMountedEmpty === false) {
            // 默认只从该产品还有库存的储位批次中，按先进先出原则取
            $query = $query->where('mounted_count', '>', 0)->orderBy('bulk_storage_box_items.put_on_at', 'asc');
        } else {
            // 强制忽略该产品是否有库存，取最后一次上架的批次
            $query = $query->orderBy('bulk_storage_box_items.put_on_at', 'desc');
        }


        // 提拣货物最后更新时间必须早于该订单最早可打印拣货单的时间
        if ($pickBefore) {
            $query = $query->where('bulk_storage_box_items.created_at', '<=', $pickBefore);
        }

        // 小转大，大宗头程，退仓扫描 按顺序提取
        foreach ($sources as $source) {
            $sourceQuery = clone $query;

            // 来自转运头程所占用的储位，要求根据指定的「头程箱子」找到指定的「储位箱子」
            // 头程箱子与储位箱子的映射关系在BulkStorageBoxMap中，
            if ($isTransport === true) {
                if (!$entryBoxIds) {
                    $entryBoxIds = [];
                }

                $sourceQuery = $sourceQuery->whereHas('box.boxMap', function ($q) use ($entryBoxIds) {
                    $q->whereIn('bulk_warehouse_entry_box_id', $entryBoxIds);
                });
            }
            $sourceItems = $sourceQuery
                ->whereHas('box.container', function ($query) use ($source, $boxType) {
                    return $query
                        ->where('source', $source)
                        ->whereIn('type', $boxType);
                })
                ->get();
            if ($sourceItems->isNotEmpty()) {
                $items = $items->merge($sourceItems);
            }
        }

        // 卡车批次 提取
        $truckQuery = clone $query;

        // Deprecated: 2021-09-08 如果使用指定的储位箱子,存在可能扣减其他头程箱子对应的储位箱子的库存情况
        // Deprecated: 2021-09-08 所以取所有头程箱子的库存
        if ($isTransport === true) {
            if (!$entryBoxIds) {
                $entryBoxIds = [];
            }

            //$entryId = BulkWarehouseEntryBox::query()->whereIn('id', $entryBoxIds)->pluck('entry_id');
            //$entryBoxIds = BulkWarehouseEntryBox::query()->whereIn('entry_id', $entryId)->pluck('id');

            $truckQuery = $truckQuery->whereHas('box.boxMap', function ($q) use ($entryBoxIds) {
                $q->whereIn('bulk_warehouse_entry_box_id', $entryBoxIds);
            });
        }

        $truckItems = $truckQuery
            ->whereHas('box.container', function ($query) use ($truckType) {
                return $query->whereIn('type', $truckType);
            })
            ->get();
        if ($truckItems->isNotEmpty()) {
            $items = $items->merge($truckItems);
        }

        return $items;
    }

    public static function allocateContainer(BulkWarehouseBox $box)
    {
        $userId = $box->userId();
        $source = $box->sourceFrom();
        $storageType = $box->storageType();
        $warehouseId = $box->warehouseId();

        $container = null;
        $existsContainer = null;

        if (!in_array($storageType, BulkWarehouseBox::supportStorageTypes())) {
            throw new InventoryException("尝试获取不支持的储位类型");
        }

        //通过dispatch-service获取可用储位
        $service = app('dispatch_service');
        $bulkStorage = $service->getBulkStorage($warehouseId, $storageType);
        if (empty($bulkStorage)) {
            throw new InventoryException('没有多余的储位可使用');
        }

        $bulkStorageIds = array_column($bulkStorage, 'container_id');

        $containerQuery = BulkWarehouseStorage::query()
            ->where('warehouse_id', $warehouseId)
            ->where('type', $storageType)
            ->orderBy('numeric_container_id', 'asc');

        // 每次分配都获取一个新的储位
        if (BulkWarehouseBox::shouldAlwaysAllocateNewContainer($storageType)) {
            $container = $containerQuery->whereNull('user_id')->whereIn('container_id', $bulkStorageIds)->first();
        } else {
            $existsContainerQuery = clone $containerQuery;
            $existsContainerQuery = $existsContainerQuery
                ->where('user_id', $userId)
                ->where('source', $source);

            if ($source == self::SOURCE_RETURN_PLAN_ENTRY) {
                // 退仓储位占用 每个储位放置的箱子不超过30个
                $existsContainer = $existsContainerQuery
                    ->withCount('storageBoxes')
                    ->get()
                    ->filter(function ($container) {
                        return $container->storage_boxes_count < 30;
                    })
                    ->first();
            } elseif ($source == self::SOURCE_FROM_COMMODITY) {
                $commodityId = $box->getMeta('commodity_id');
                // 小包产品转大宗上架 以原小包的体积每个储位最多放2立方米
                $existsContainer = $existsContainerQuery
                    ->whereHas('storageBoxes.items', function ($query) use ($commodityId) {
                        return $query->where('commodity_id', $commodityId);
                    })
                    ->get()
                    ->filter(function ($container) {
                        return $container->storageBoxes->reduce(function ($carry, $box) {
                                return $carry + $box->items->sum(function ($item) {
                                        return $item->mounted_count * $item->commodity->volume('m');
                                    });
                            }, 0) < 2;
                    })
                    ->first();
            } elseif ($source == self::SOURCE_WAREHOUSE_ENTRY) {
                // 大宗头程上架 每个储位放置的箱子不超过20个
                $tracking = $box->trackingNumber();
                $existsContainerList = $existsContainerQuery
                    ->withCount('storageBoxes')
                    ->whereHas('storageBoxes', function ($query) use ($tracking) {
                        return $query->where('tracking_no', $tracking);
                    })
                    ->get();

                // 非转运普通批次；每个头程上架的储位内限制放置20个箱子
                // 转运普通批次 和 转运卡车批次；每个头程上架的储位内无限放置箱子
                if ($storageType == self::TYPE_BOX) {
                    $existsContainerList = $existsContainerList->filter(function ($container) {
                        return $container->storage_boxes_count < 20;
                    });
                }

                $existsContainer = $existsContainerList->first();
            }

            $container = $existsContainer ?? $containerQuery->whereNull('user_id')->whereIn('container_id', $bulkStorageIds)->first();
        }

        if (is_null($container)) {
            throw new InventoryException('没有多余的储位可使用');
        }

        return $container;
    }


    public static function putAway(BulkWarehouseBox $box)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING);

        $storageBatch = $box->getMeta('storageBatch');
        $putOnAt = $storageBatch->put_at; //上架时间
        $storageBox = null;

        // 退仓占用的储位，同一个tracking可以继续往里填充货物（如异常货物上架时）
        // 往已有的箱子里装填货物
        if ($box->sourceFrom() == self::SOURCE_RETURN_PLAN_ENTRY) {
            $storageBox = BulkStorageBox::query()
                ->where('tracking_no', $box->trackingNumber())
                ->first();

            if ($storageBox) {
                $container = $storageBox->container;
                // Tracking已存在
                foreach ($box->items() as $boxItem) {
                    $newItem = [
                        'commodity_id' => $boxItem['commodity_id'],
                        'commodity_type' => BulkCommodity::class,
                        'mounted_count' => $boxItem['count'],
                        'count' => $boxItem['count'],
                    ];

                    $currentItem = $storageBox->items()
                        ->where('commodity_id', $boxItem['commodity_id'])
                        ->first();

                    // 在新建或已有的 BoxItem 上新增库存数
                    if ($currentItem) {
                        $newItem['mounted_count'] += $currentItem->mounted_count;
                        $newItem['count'] += $currentItem->count;
                        $currentItem->update($newItem);
                    } else {
                        if (!$storageBatch->exists) {
                            $storageBatch->save();
                        }
                        $newItem['storage_batch_id'] = $storageBatch->id;
                        $newItem['put_on_at'] = $putOnAt;
                        $createdBoxItem = $storageBox->items()->create($newItem);
                        // 新建上架商品批次记录
                        BulkWarehousesPutCommodityBatch::tryGenerate($storageBatch, $createdBoxItem);
                    }
                }
            }
        }

        // 非退仓占用的储位 或 退仓占用的储位，但当前tracking不存在
        // 新分储位，或往已有的储位里整箱装填
        if (!$storageBox) {
            // Tracking不存在，或Tracking已存在但所在储位还未装满
            // 重新分配储位或获取可用储位，新建Box以及BoxItem
            $container = self::allocateContainer($box);
            $storageBox = $container->storageBoxes()->create([
                'tracking_no' => $box->trackingNumber(),
                'boxId' => $box->getMeta('boxId'),
            ]);

            // TODO 卡车批次的转运头程不得不拆箱并平均分配货物到储位箱子中
            // 因此需要保存 储位箱子 与 头程箱子 的对应关系
            $boxIds = $box->getMeta('entryBoxIds');
            if ($boxIds) {
                foreach ($boxIds as $boxPrimaryId) {
                    $storageBox->boxMap()->updateOrCreate(
                        ['bulk_warehouse_entry_box_id' => $boxPrimaryId],
                        ['bulk_warehouse_entry_box_id' => $boxPrimaryId]
                    );
                }
            }

            foreach ($box->items() as $boxItem) {
                if (!$storageBatch->exists) {
                    $storageBatch->save();
                }
                $createdBoxItem = $storageBox->items()->create([
                    'commodity_id' => $boxItem['commodity_id'],
                    'commodity_type' => BulkCommodity::class,
                    'mounted_count' => $boxItem['count'],
                    'count' => $boxItem['count'],
                    'put_on_at' => $putOnAt,
                    'storage_batch_id' => $storageBatch->id,
                ]);
                // 新建上架商品批次记录
                BulkWarehousesPutCommodityBatch::tryGenerate($storageBatch, $createdBoxItem);
            }
        }

        // 尝试占用储位
        $container->tryHold($box->userId(), $box->sourceFrom());

        // 上架所分配的储位ID
        return $container;
    }

    public static function outbound($commodityId, $warehouseId, $needCount, $isTransport = false, $entryBoxIds = null)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING);

        $commodity = BulkCommodity::find($commodityId);
        if (!$commodity) {
            throw new InventoryException(__('exceptions.commodity-not-found', ['commodityId' => $commodityId]));
        }

        $mountedTotalCount = 0;
        $items = self::getOrderedContainers($commodityId, $warehouseId, $isTransport, $entryBoxIds);
        foreach ($items as $item) {
            $mountedTotalCount += $item->mounted_count;
        }

        if ($needCount > $mountedTotalCount) {
            throw new InventoryException(__('exceptions.out-of-stock', ['SKU' => $commodity->SKU, 'needCount' => $needCount, 'totalCount' => $mountedTotalCount]));
        }

        $remainNeedCount = $needCount;

        \DB::transaction(function () use ($warehouseId, $items, $remainNeedCount) {
            foreach ($items as $item) {
                $logBuilder = new BulkWarehouseStorageOutboundLogBuilder();
                $logBuilder->setWarehouseId($warehouseId);
                $logBuilder->setRemainNeedCount($remainNeedCount);
                $logBuilder->saveLog($item);
                // 该位置扣完之后还缺多少
                $itemRemainCount = $item->mounted_count - $remainNeedCount;

                $box = $item->box;

                /** @var BulkWarehouseStorage $container */
                $container = self::find($box->container_id); // 储位表主键

                $log = new ModelLog();
                $log->warehouse_id = $warehouseId;

                $logMeta = [
                    'change-type' => 'outbound',
                    'container_id' => $box->container_id,
                    'box_id' => $box->id,
                    'box_item_id' => $item->id,
                    'commodity_id' => $item->commodity_id,
                ];
                $log->event = InventoryLog::EVENT_BULK_STORAGE_CHANGE;
                $log->change_method = InventoryLog::METHOD_OUTBOUND;
                $log->commodity_id = $item->commodity_id;
                $log->commodity_name = $item->commodity->declareChineseName;
                $log->commodity_barcode = $item->commodity->barCode;
                $log->container_id = $container->id;
                $log->container = $container->container_id;
                $log->user_id = $item->commodity->user_id;

                // 满足扣减条件
                if ($itemRemainCount >= 0) {
                    $logMeta['count'] = $remainNeedCount;
                    $log->deduce_quantity = $remainNeedCount;
                    $log->before_quantity = $item->mounted_count;
                    $log->after_quantity = $item->mounted_count - $remainNeedCount;

                    $log->meta = $logMeta;
                    $container->logs()->save($log);

                    $this->cacheChangedStorage(
                        $container->id,
                        $container->container_id,
                        $container->warehouse_id,
                        $box->tracking_no,
                        $remainNeedCount
                    );

                    $item->mounted_count -= $remainNeedCount;
                    $item->save();

                    // 尝试释放tracking和container
                    if ($itemRemainCount == 0) {
                        $box->tryRelease();
                    }
                    $container->tryRelease();
                    break;
                } else {
                    $logMeta['count'] = $item->mounted_count;

                    $log->deduce_quantity = $logMeta['count'];
                    $log->before_quantity = $item->mounted_count;
                    $log->after_quantity = 0;

                    $log->meta = $logMeta;
                    $container->logs()->save($log);

                    $remainNeedCount = -$itemRemainCount;

                    $this->cacheChangedStorage(
                        $container->id,
                        $container->container_id,
                        $container->warehouse_id,
                        $box->tracking_no,
                        $item->mounted_count
                    );

                    // 扣完当前位置
                    $item->mounted_count = 0;
                    $item->save();

                    // 尝试释放tracking和container
                    $box->tryRelease();
                    $container->tryRelease();
                    continue;
                }
            }
        });

        // 出库所使用的储位ID数组
//        return self()
    }

    public static function scatterPutawayWithNewContainer($commodityId, $warehouseId, $addCount, $logMeta)
    {
        try {
            $commodity = BulkCommodity::findOrFail($commodityId);
            $warehouse = Warehouse::findOrFail($warehouseId);

            \DB::transaction(function () use ($commodity, $warehouse, $addCount, $logMeta) {

                $putOnAt = Carbon::now();
                $before_count = $commodity->warehouseMountedCountRealTime($warehouse->id);

                $bulkWarehouseBox = BulkWarehouseBox::putAwayBuild(
                    [
                        'commodity' => $commodity,
                        'count' => $addCount
                    ],
                    $warehouse->id,
                    BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY,
                    null,
                    false,
                    false
                );

                //创建上架批次记录
                $storageBatch = new BulkWarehousesPutStorageBatch();
                $storageBatch->user_id = $bulkWarehouseBox->userId();
                $storageBatch->warehouse_id = $bulkWarehouseBox->warehouseId();
                $storageBatch->source = $bulkWarehouseBox->sourceFrom();
                $storageBatch->source_id = null;
                $storageBatch->put_at = $putOnAt;
                $storageBatch->save();

                $bulkWarehouseBox->setMeta('storageBatch', $storageBatch);

                // 储位变更
                // 大宗/退仓 储位/Box/BoxItems的占用
                $container = BulkWarehouseStorage::putAway($bulkWarehouseBox);

                // log记录
                $logString = "特殊上架 | 储位:{$container->id},类型:{$container->type},来源:{$container->source},商品:{$commodity->id},上架到大批次:{$storageBatch->id},数量{$addCount}";
                Helper::writeLog('bulk-scatter', $logString);

                $logMeta['storageBatch'] = $storageBatch->id;
                $params = [
                    'meta' => $logMeta,
                    'event' => InventoryLog::EVENT_BULK_SCATTERED_CHANGE,
                    'warehouse_id' => $warehouse->id,
                    'change_method' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
                    'add_quantity' => $addCount,
                    'deduce_quantity' => 0,
                    'before_quantity' => $before_count,
                    'after_quantity' => $before_count + $addCount,
                    'commodity_id' => $commodity->id,
                    'commodity_name' => $commodity->declareChineseName,
                    'commodity_barcode' => $commodity->barCode,
                    'user_id' => $commodity->user_id,
                    'container_id' => $container->id,
                    'container' => $container->container_id,
                ];
                $modelLog = $commodity->logs()->save(
                    ModelLog::build($params)
                );

                $logger = new BulkWarehouseInventoryLogger();
                $logger->setMeta($logMeta);
                $logger->setBulkCommodity($commodity);
                $logger->setBeforeQuantity($before_count);
                $logger->setAddQuantity($addCount);
                $logger->setContainerId($container->id);
                $logger->setContainers($container->container_id);
                $logger->setWarehouseId($warehouse->id);
                $builder = new BulkScatteredPutAwayLogBuilder();
                $builder->setChangedLog($logger);
                $builder->saveLog();

                // 增加仓库统计总数
                $commodity->addWarehouseMountedCount($addCount, $warehouse->id);
            });
        } catch (\Exception $e) {
            throw $e;
        }
    }


    public function getChangedStorages()
    {
        return $this->changedStorages;
    }

    public function cacheChangedStorage($containerID, $container, $warehouseID, $tracking, $count)
    {
        /*
         * [
         *   [
         *     'container_id' => '',
         *     'tracking' => '',
         *     'warehouse_id' => '',
         *     'count' => ''
         *   ]
         * ]
         */
        $found = null;
        foreach ($this->changedStorages as $key => $storage) {
            if (
                $storage['container_id'] == $containerID &&
                $storage['container'] == $container &&
                $storage['warehouse_id'] == $warehouseID &&
                $storage['tracking'] == $tracking
            ) {
                $found = $key;
            }
        }

        if (is_null($found)) {
            $this->changedStorages[] = [
                'container_id' => $containerID,
                'container' => $container,
                'warehouse_id' => $warehouseID,
                'tracking' => $tracking,
                'count' => $count,
            ];

            return;
        }

        $this->changedStorages[$found]['count'] += $count;
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            'admin.bulk-warehouse-storages.full-access',
            $currentWarehouse
        );
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
        self::observe(UserDisableObserver::class);
    }
}

//class BulkStorageCache
//{
//    private $changedStorages = [];
//
//    public function result()
//    {
//        return $this->changedStorages;
//    }
//
//    public function cacheChangedStorage($containerID, $container, $warehouseID, $tracking, $count)
//    {
//        /*
//         * [
//         *   [
//         *     'container_id' => '',
//         *     'tracking' => '',
//         *     'warehouse_id' => '',
//         *     'count' => ''
//         *   ]
//         * ]
//         */
//        $found = null;
//        foreach ($this->changedStorages as $key => $storage) {
//            if (
//                $storage['container_id'] == $containerID &&
//                $storage['container'] == $container &&
//                $storage['warehouse_id'] == $warehouseID &&
//                $storage['tracking'] == $tracking
//            ) {
//                $found = $key;
//            }
//        }
//
//        if (is_null($found)) {
//            $this->changedStorages[] = [
//                'container_id' => $containerID,
//                'container' => $container,
//                'warehouse_id' => $warehouseID,
//                'tracking' => $tracking,
//                'count' => $count,
//            ];
//
//            return;
//        }
//
//        $this->changedStorages[$found]['count'] += $count;
//    }
//}
