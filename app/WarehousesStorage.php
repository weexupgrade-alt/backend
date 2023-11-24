<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\Notify\Feishu;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $maxcount 最大存放数量
 * @property string $storage_area 储位区域：流通区|密集区
 * @property bool $for_shipping
 * @property Commodity $commodity
 * @property Collection $storageCommodity
 * @property int|null $count
 * @property int|null $take_batch_id
 * @property string|null $take_batch_time
 * @property Collection $backlogs
 */
class WarehousesStorage extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

//    use \Rennokki\QueryCache\Traits\QueryCacheable;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

    public const AVAILABLE_STATUS_OCCUPY = 'occupy'; // 储位被占据
    public const AVAILABLE_STATUS_NOT_OCCUPY = 'not_occupy'; // 储位未被占据

    public const CAPACITY_STATUS_FULL = 'full'; // 储位已满
    public const CAPACITY_STATUS_NOT_FULL = 'not_full'; // 没有装满
    public const CAPACITY_STATUS_EMPTY = 'empty'; // 储位为空
    public const CAPACITY_STATUS_OVERSHOOT = 'overshoot'; // 储位超放

    public const REDIS_LOCK_OCCUPY_RELEASE_NAME = 'redis_lock_occupy_release_storage_id_%s';

    public static function lockStorageOccupyRelease($id)
    {
        $key = vsprintf(self::REDIS_LOCK_OCCUPY_RELEASE_NAME, [$id]);
        $lock = Cache::get($key);
        if ($lock) {
            throw new LogicException('此储位正在被占据，请5秒钟后在进行操作');
        }
        Cache::put($lock, 1, 5);
    }

    protected $fillable = [
        'container_id',
        'commodity_id',
        'release_at',
        'warehouse_id',
        'maxcount',
        'is_full'
    ];

    protected $appends = [
        'total_mounted_count',
        'can_count',
    ];

    public function getAvailableStatusName()
    {
        return [
            self::AVAILABLE_STATUS_OCCUPY => '储位被占据',
            self::AVAILABLE_STATUS_NOT_OCCUPY => '储位未被占据',
        ];
    }

    public function getCapacityStatusName()
    {
        return [
            self::CAPACITY_STATUS_FULL => '储位已满',
            self::CAPACITY_STATUS_NOT_FULL => '储位未满',
            self::CAPACITY_STATUS_EMPTY => '储位为空',
            self::CAPACITY_STATUS_OVERSHOOT => '储位超放',
        ];
    }

    /**
     * 储位当前容量状态
     * @return string 容量状态：full 储位已满， not_full 储位未满， empty 储位为空
     */
    public function getCapacityStatus(): string
    {
        // 拿取自身最大容量
        $maxcount = $this->maxcount;
        // 获取对应批次占据的数量
        $totalMountedCount = $this->total_mounted_count;
        $residue = $maxcount - $totalMountedCount;

        if ($totalMountedCount == 0 && $maxcount == 0) {
            // 同时都为0，这返回储位为空
            return self::CAPACITY_STATUS_EMPTY;
        }
        if ($residue > 0) {
            // 未满
            return self::CAPACITY_STATUS_NOT_FULL;
        }
        if ($residue == 0) {
            // 已满
            return self::CAPACITY_STATUS_FULL;
        }
        return self::CAPACITY_STATUS_OVERSHOOT;
    }

    /**
     * 获取储位可继续存放数量
     * @return int
     */
    public function getStashCount(): int
    {
        // 拿取自身最大容量
        $maxcount = $this->maxcount;
        // 获取对应批次占据的数量
        $totalMountedCount = $this->total_mounted_count;
        return $maxcount - $totalMountedCount >= 0 ? $maxcount - $totalMountedCount : 0;
    }

    /**
     * 查看储位是否未满
     * @return bool true 储位未满，  false 储位已满
     */
    public function isNotFull(): bool
    {
        return in_array($this->getCapacityStatus(), [
            self::CAPACITY_STATUS_NOT_FULL,
            self::CAPACITY_STATUS_EMPTY,
        ]);
    }

    /**
     * 设置储位为可发货储位
     * @param bool $isForShipping true：设置当前储位为可发货储位， false：设置当前储位是不可发货储位
     * @return void
     */
    public function setForShippingValue(bool $isForShipping): void
    {
        $this->for_shipping = $isForShipping;
        $this->save();
    }

    /**
     * 设置储位最大发货数量
     * @param int $count
     * @return void
     */
    public function setMaxCount(int $count): void
    {
        $this->maxcount = $count;
        $this->save();
    }

    public function storageCommodity()
    {
        return $this->hasMany(WarehousesStorageCommodity::class, 'container_id', 'container_id')
            ->where('warehouse_id', $this->warehouse_id)
            ->where('storage_area', $this->storage_area)
            ->orderBy("put_on_at", "asc");
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }

    public function getCanCountAttribute()
    {
        return $this->getStashCount();
    }

    public function getTotalMountedCountAttribute()
    {
        return $this->storageCommodity()->sum('mounted_count');
    }

    public static function currentTotalCount($commodityId, $warehouseId = null)
    {
        $query = WarehousesStorageCommodity::query()
            ->where('commodity_id', $commodityId);
//            ->where('container_id', $containerId)
//            ->where('storage_area', $storageArea);

        if ($warehouseId) {
            $query = $query->where('warehouse_id', $warehouseId);
        }

        return $query->sum('mounted_count');
    }

    public static function findContainer($commodityId, $warehouseId)
    {
        return WarehousesStorage::where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'asc')
            ->first();
    }

    /**
     * 仓库管理人员传递的储位上架数据，进行一个数据合理性的判断
     * @param $shelvesData
     * @param $warehouseId
     * @return void
     */
    public static function tryHoldJudge($shelvesData, $warehouseId)
    {
        /**
         * 1. 不是首次上架如果摆放了流通区，那么查看是否有密集区，如果有报错
         * 2. 不可以占用多个流通区
         * 3. 传递的储位 和储位区域要能对应的上
         * 4. 同个储位不能占用多个商品
         * 5. 上架的商品数量 + 储位已有的数量 不能大于储位容量
         * 6. 如果是首次上架，那么记录上架区域
         * 7. 如果是首次上架密集区，那么查看流通区是否放满了，没放满则要求放满
         * 8. 商品首次上架，如果上架的有流通区和密集区，那么流通区要放满
         */
        // 方便排查商品是否占用了两个流通区
        $commodityAndArea = [];
        // 商品首次上架 记录发货区域
        $firstCommodityAndArea = [];
        foreach ($shelvesData as $shelves) {
            $containerId = $shelves['container_id'];
            $commodityId = $shelves['commodity_id'];
            $storageArea = $shelves['storage_area'];
            $maxcount = intval($shelves['maxcount']);
            $count = intval($shelves['count']);
            $sku = $shelves['SKU'];

            // 查询提交的储位是否在系统内
            $container = WarehousesStorage::query()
                ->where('container_id', $containerId)
                ->where('warehouse_id', $warehouseId)
                ->where('storage_area', $storageArea)
                ->first();
            if (empty($container)) {
                throw new InventoryException('提交的储位：' . $containerId . '，不存在于系统内');
            }
            // 储位有商品记录了，查看和现在准备上的商品是否一致。
            if (!empty($container->commodity_id)) {
                if ($container->commodity_id != $commodityId) {
                    Helper::writeLog('storage-3-0-put-away-try-hold-error', '$containerId' . ':' . $container->id . '；新上架商品id：' . $commodityId . '；仓库id：' . $warehouseId);
                    throw new InventoryException('储位编号：' . $containerId . '，此储位已经有其他商品了');
                }
                if (($container->total_mounted_count + $count) > $maxcount) {
                    throw new InventoryException('储位编号：' . $containerId . '，储位容量不足，储位已有数量：' . $container->total_mounted_count . '，请增大储位容量');
                }
            } else {
                // 首次上架，如果商品数量大于最大容量进行报错
                if ($count > $maxcount) {
                    throw new InventoryException('储位编号：' . $containerId . '，上架数量不能大于最大存放数量');
                }
                // 首次上架，记录发货区域
                $firstCommodityAndArea[$commodityId][] = $storageArea;
                // 如果是首次上架， 如果上架的是流通区，那么查看是否给流通区占满了
                // 如果没有占满，那么查看是否同时也上架了密集区，如果上架的有密集区，那么进行报错
                if ($storageArea == Warehouse::AREA_RACK) {
                    if ($count < $maxcount) {
                        $exits = collect($shelvesData)->filter(function ($row) use ($commodityId) {
                            return ($row['commodity_id'] == $commodityId && $row['storage_area'] == Warehouse::AREA_STACK);
                        })->isNotEmpty();
                        if ($exits) {
                            throw new InventoryException('商品：' . $sku . '；流通区未放满，不可以上架密集区');
                        }
                    }
                } else {
                    // 查找一下商品是否有流通区储位, 如果有流通区储位，那么不算是首次上架
                    $warehouseStorageTemp = WarehousesStorage::query()
                        ->where([
                            'commodity_id' => $commodityId,
                            'warehouse_id' => $warehouseId,
                            'storage_area' => Warehouse::AREA_RACK,
                        ])->exists();
                    if (!$warehouseStorageTemp) {
                        // 如果此商品没有流通区，那么走下面的逻辑，验证下发货区域
                        // 如果是首次上架往密集区放，那么判断，这个商品是否之前占据过储位，看下发货区域是否有此商品记录
                        $warehouseCommodityArea = WarehouseCommoditiesArea::query()
                            ->where('commodity_id', $commodityId)
                            ->where('warehouse_id', $warehouseId)
                            ->first();
                        if ($warehouseCommodityArea) {
                            // 如果存在, 查看下发货区域是否是流通区， 如果之前的发货区域是流通区，那么查看本次上架 流通区是否放满，如果不满，或者没有放流通区则报错
                            if ($warehouseCommodityArea->storage_area == Warehouse::AREA_RACK) {
                                $exits = collect($shelvesData)->filter(function ($row) use ($commodityId) {
                                    return ($row['commodity_id'] == $commodityId && $row['storage_area'] == Warehouse::AREA_RACK);
                                })->isNotEmpty();
                                // 本次上架没有上到流通区
                                if (!$exits) {
                                    throw new LogicException('商品：' . $sku . '；此商品之前的发货区域是流通区，流通区未放满之前不能进入密集区');
                                }
                                // 如果有往流通区上，那么判断流通区放满了没有
                                $shelvesCount = collect($shelvesData)->filter(function ($row) use ($commodityId) {
                                    return ($row['commodity_id'] == $commodityId && $row['storage_area'] == Warehouse::AREA_RACK);
                                })->sum('count');
                                // 拿到设置的储位最大容量
                                $shelvesMaxCount = collect($shelvesData)->filter(function ($row) use ($commodityId) {
                                    return ($row['commodity_id'] == $commodityId && $row['storage_area'] == Warehouse::AREA_RACK);
                                })->first();
                                $shelvesMaxCount = $shelvesMaxCount['maxcount'];
                                if ($shelvesCount < $shelvesMaxCount) {
                                    throw new LogicException('商品：' . $sku . '；此商品之前的发货区域是流通区，本次上架流通区上架了：' . $shelvesCount . '个，流通区最大容量：' . $shelvesMaxCount . '个，流通区没有满之前不能上架密集区');
                                }
                            }
                        }
                    }
                }
            }

            // 如果上架的是首次上架密集区，那么查看流通区是否放满
            if ($container->storage_area == Warehouse::AREA_STACK) {
                // 查看是否已经有密集区储位了， 如果有则说明不是首次上架密集区，不处理
                $containerStack = WarehousesStorage::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('commodity_id', $commodityId)
                    ->where('storage_area', Warehouse::AREA_STACK)
                    ->exists();
                if (!$containerStack) {
                    // 如果此商品还没上架过密集区，那么看一下流通区是否放满了
                    $containerRack = WarehousesStorage::query()
                        ->where('warehouse_id', $warehouseId)
                        ->where('commodity_id', $commodityId)
                        ->where('storage_area', Warehouse::AREA_RACK)
                        ->first();
                    // 如果没有流通区则直接跳过不处理，说明商品是直接上架密集区的
                    if (!is_null($containerRack)) {
                        if ($containerRack->getCapacityStatus() != self::CAPACITY_STATUS_FULL) {
                            // 如果储位容量不是满的，则查看本次上架的是否有次流通区的商品。看看加起来是否能满
                            $sumCount = collect($shelvesData)->filter(function ($row) use ($containerRack, $commodityId) {
                                return ($row['commodity_id'] == $commodityId && $row['container_id'] == $containerRack->container_id);
                            })->sum('count');
                            // 如果本次还准备上架此储位的商品数量 还是没有放满，那么进行报错
                            if ($sumCount + $containerRack->total_mounted_count < $containerRack->maxcount) {
                                throw new LogicException('商品：' . $sku . '；流通区未放满，不能存放到密集区');
                            }
                        }
                    }
                }

                // 如果是上架到密集区，要根据 config/stack_storage.php 来校验，该用户是否能上到这个区域
                $commodity = Commodity::find($commodityId);
                $container->canPutAwayToStackContainer($commodity->user_id);
            }

            // 如果上架的是流通区，那么要判断当前商品是否占用的有密集区，如果占用的有密集区那么则报错
            if ($container->storage_area == Warehouse::AREA_RACK) {
                $containerStack = WarehousesStorage::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('commodity_id', $commodityId)
                    ->where('storage_area', Warehouse::AREA_STACK)
                    ->exists();
                if ($containerStack) {
                    throw new InventoryException('SKU：' . $sku . '，此商品有密集区储位，不可以上架流通区');
                }
                // 如果占用的是流通区，那么判断此商品是否占据过流通区，不可占据多个流通区
                $containerRack = WarehousesStorage::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('commodity_id', $commodityId)
                    ->where('storage_area', Warehouse::AREA_RACK)
                    ->where('container_id', '!=', $containerId)
                    ->exists();
                if ($containerRack) {
                    throw new InventoryException('SKU：' . $sku . '，此商品已经有流通区储位，不能开通新的流通区');
                }
            }
            // 记录下商品对应的上架区域，方便一会判断是否有一个商品上架多个流通区的情况
            $commodityAndArea[$commodityId][] = $storageArea;
        }
        // 判断同一个商品是否占用了多个流通区
        foreach ($commodityAndArea as $item) {
            $counted = array_count_values($item);
            if (isset($counted[Warehouse::AREA_RACK]) && $counted[Warehouse::AREA_RACK] > 1) {
                throw new InventoryException('一个SKU不可以上架多个流通区');
            }
        }
        // 记录商品发货区域
        foreach ($firstCommodityAndArea as $commodityId => $item) {
            $storageArea = in_array(Warehouse::AREA_RACK, $item) ? Warehouse::AREA_RACK : Warehouse::AREA_STACK;

            // 如果本商品在此仓库已经有过发货区域，那么不记录
            $exits = WarehouseCommoditiesArea::query()
                ->where('warehouse_id', $warehouseId)
                ->where('commodity_id', $commodityId)
                ->exists();
            if (!$exits) {
                // 进行保存
                $model = new WarehouseCommoditiesArea();
                $model->warehouse_id = $warehouseId;
                $model->storage_area = $storageArea;
                $model->commodity_id = $commodityId;
                $model->save();
            }
        }
    }

    /**
     * @param $commodityId
     * @param $warehouseId
     * @param $count
     * @param $containerId
     * @param $storageArea
     * @return WarehousesStorage
     * @throws InventoryException
     * @throws LogicException
     */
    public static function tryHold($commodityId, $warehouseId, $count = 0, $containerId = null, $storageArea = null)
    {
        if ($count == 0) {
            throw new InventoryException('货物数量为0, 不占用储位');
        }

        if (is_null($storageArea)) {
            throw new InventoryException('上架中，缺少上架区域字段');
        }

        // 拿取需要上架的储位
        $container = self::query()
            ->where('container_id', $containerId)
            ->where('storage_area', $storageArea)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'desc')
            ->first();

        if (empty($container->commodity_id)) {
            // 占据储位， 检查锁
            self::lockStorageOccupyRelease($container->id);
        }

        $container->commodity_id = $commodityId;
        $container->save();

        return $container;
    }

    public function tryRelease($from = null)
    {
        if ($this->storageCommodity()->sum('mounted_count') > 0) {
            return;
        }

        $commodityId = $this->commodity_id;
        // 如果是流通区，且存在未释放的密集区储位，不释放
        // 但是在转移的情况下，即使存在密集区储位，也应当释放
        if ($this->storage_area == Warehouse::AREA_RACK && $from !== WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER) {
            $exists = WarehousesStorage::where('warehouse_id', $this->warehouse_id)
                ->where('storage_area', Warehouse::AREA_STACK)
                ->where('commodity_id', $this->commodity_id)
                ->exists();
            if ($exists) {
                return;
            }
        }

        // 是否可以释放，检查锁
        self::lockStorageOccupyRelease($this->id);

        $this->commodity_id = null;
        $this->maxcount = 0;
        $this->take_batch_id = null;
        $this->take_batch_time = null;
        $this->save();

        // 反过来，如果当前为释放密集区，释放完成后，要看一下，对应的流通区空了，那么释放掉
        // 但是需要例外： 补货的情况下，也许流通区是空的了，然后补货可能会把密集区库存释放掉，从而释放密集区储位。
        // 如果这时候再释放流通区储位，则库存无法安放，抛出异常。 所以下面需要排除补货的情况
        // 从密集区跨区域转移到流通区，也不能释放，否则库存无法安放
        if (
            $this->storage_area == Warehouse::AREA_STACK && !in_array($from, [
                WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER,
            ])
        ) {
            $containerRack = WarehousesStorage::where('warehouse_id', $this->warehouse_id)
                ->where('storage_area', Warehouse::AREA_RACK)
                ->where('commodity_id', $commodityId)
                ->first();
            Helper::writeLog('debug', $containerRack);
            if ($containerRack && $containerRack->getTotalMountedCountAttribute() == 0) {
                $containerRack->tryRelease();
            }
        }
    }

    public function createWarehouseStorageCommodity($count, $changeMethod, $storageArea, $putOnAt = null)
    {
        if ($count == 0) {
            throw new LogicException("try to add zero items in warehouse storage.");
        }

        return WarehousesStorageCommodity::create([
            'storage_area' => $storageArea,
            'container_id' => $this->container_id,
            'mounted_count' => $count,
            'put_on_at' => $putOnAt == null ? Carbon::now() : $putOnAt,
            'warehouse_id' => $this->warehouse_id,
            'source' => $changeMethod,
            'count' => $count,
            'commodity_id' => $this->commodity_id,
            'user_id' => $this->commodity->user_id
        ]);
    }


    public function backlogs()
    {
        return $this->hasMany(WarehousesStorageCommoditiesBacklog::class, 'warehouses_storages_id')
            ->where('commodity_id', $this->commodity_id)
            ->where('status', WarehousesStorageCommoditiesBacklog::STATUS_DRAFT);
    }

    /**
     * 统计出该储位下，商品有哪些类型的下架任务，以及数量
     * 整理组合成字符串，供补货时抛出异常使用
     */
    public function backlogTypeAndCountToMsg()
    {
        $backlogBySource = $this->backlogs->groupBy(['source','source_id']);
        $message = "储位{$this->container_id}内的{$this->commodity->barCode}，有:";
        $typeArr = [];
        foreach ($backlogBySource as $source => $sourceArray) {
            $typeArr[] = count($sourceArray) . "条" . WarehousesStorageCommoditiesBacklog::sourceToName($source) . "任务";
        }
        $message .= implode("、", $typeArr);
        $message .= '需处理，全部处理完后才能发起补货';
        return $message;
    }

    /**
     * 统计当前仓库，待下架的数量
     */
    public function updateLockCount()
    {
        $this->lock_count = $this->backlogs()->sum('count');
        $this->save();
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can("admin.warehouse-storages.full-access", $currentWarehouse);
    }

    public static function boot()
    {
        parent::boot();

        self::updating(function (WarehousesStorage $container) {
            if ($container->maxcount < $container->getTotalMountedCountAttribute()) {
                $message = "储位：{$container->id},container_id: {$container->container_id} 库存大于最大容量,
                库存:{$container->getTotalMountedCountAttribute()}, 最大容量: {$container->maxcount}";
                Helper::writeLog('container', $message);
                Feishu::sendNotifyText($message);
                throw new InventoryException("当前储位库存大于最大容量");
            }
        });
    }


    /**
     * 获得商品转移推荐储位
     * 返回数组
     */
    public static function getCommodityTransferContainer($commodityId, $warehouseId, $storageArea, $fromContainer, $type)
    {
        Helper::writeLog('transfer', "start:");
        Helper::writeLog('transfer', "commodity: $commodityId,
            warehouse: $warehouseId, storageArea: $storageArea ");
        Helper::writeLog('transfer', $fromContainer);
        $count = $fromContainer->total_mounted_count;
        if ($count == 0) {
            Helper::writeLog('transfer', "count is 0");
            throw new InventoryException('商品库存为0，无需转移');
        }
        $recommendContainers = [];
        // 流通区推荐一个，可以放下当前库存的储位
        if ($storageArea == Warehouse::AREA_RACK) {
            $container = null;
            // 如果是跨区域转移到流通区，那么先看该商品有无占据流通区储位
            if ($type == WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER) {
                $container = self::where('warehouse_id', $warehouseId)
                    ->where('storage_area', Warehouse::AREA_RACK)
                    ->where('commodity_id', $commodityId)
                    ->orderBy('container_id', 'asc')
                    ->first();
            }
            if (!$container) {
                $container = self::where('warehouse_id', $warehouseId)
                    ->where('storage_area', Warehouse::AREA_RACK)
                    ->where('commodity_id', null)
                    ->orderBy('container_id', 'asc')
                    ->first();
            }
            Helper::writeLog('transfer', "get container");
            Helper::writeLog('transfer', $container);
            if (!$container) {
                throw new LogicException('无法找到一个能放下当前库存的空储位，库存为：' . $count);
            }
            $recommendContainers[] = $container;
        } elseif ($storageArea == Warehouse::AREA_STACK) {
            // 先找这个商品当前占据的密集区储位，把能够放下的储位都找出来
            $stackContainers = self::where('warehouse_id', $warehouseId)
                ->where('storage_area', Warehouse::AREA_STACK)
                ->where('commodity_id', $commodityId)
                ->where('id', '!=', $fromContainer->id) //排除自身
                ->orderBy('maxcount', 'desc') // 按照容量排序
                ->get();
            // 只需要能放下库存的储位
            foreach ($stackContainers as $container) {
                if ($container->maxcount >= (int)$container->total_mounted_count + (int)$count) {
                    $recommendContainers[] = $container;
                }
            }
            Helper::writeLog('transfer', "get containers");
            Helper::writeLog('transfer', $recommendContainers);
            if (count($recommendContainers) == 0) { // 如果已有储位放不下，则推荐一个空储位
                $container = self::where('warehouse_id', $warehouseId)
                    ->where('storage_area', Warehouse::AREA_STACK)
                    ->where('commodity_id', null)
                    ->orderBy('id', 'asc')
                    ->first();
                if (!$container) {
                    throw new LogicException('无法找到一个能放下当前库存的空储位，库存为：' . $count);
                }
                $recommendContainers[] = $container;
            }
        }
        return $recommendContainers;
    }

    /**
     * 获得当前储位，有多少库存被下架方案锁定了
     * @return int
     */
    public function countLocked()
    {
        // 拿到所有批次
        $batches = $this->storageCommodity()
            ->where('mounted_count', '>', 0)
            ->get();
        $lockedCount = 0;
        // 依次统计每个批次的锁定数量
        foreach ($batches as $batch) {
            $lockedCount += $batch->backlogsDraft()->sum('count');
        }
        return $lockedCount;
    }

    /**
     * 获得当前储位，有多少库存未被锁定
     * @return int
     */
    public function countFree()
    {
        return $this->getTotalMountedCountAttribute() - $this->countLocked();
    }


    /**
     * @param $userId
     * 判断一个用户，是否能上架到一个密集区储位
     * 如果不能上到某个区域，那么抛出异常，并告知原因
     */
    public function canPutAwayToStackContainer($userId)
    {
        // 如果是流通区，那么不需要判断
        if ($this->storage_area == Warehouse::AREA_RACK) {
            return true;
        }

        $allUserConfig = config('stack_storage');
        if (!$allUserConfig['open']) { //是否启用了配置
            return true;
        }
        // 如果存在配置，则判断是否在配置范围内
        if (isset($allUserConfig[$userId]) && isset($allUserConfig[$userId][$this->warehouse_id])) {
            if (
                $this->container_id < $allUserConfig[$userId][$this->warehouse_id]['start']
                || $this->container_id > $allUserConfig[$userId][$this->warehouse_id]['end']
            ) {
                throw new LogicException("用户{$userId}上架密集区，只能上到 {$allUserConfig[$userId][$this->warehouse_id]['start']}-{$allUserConfig[$userId][$this->warehouse_id]['end']} 区间内的储位");
            }
        } else {
            // 该用户没有配置，但却准备上架任意一个配置了的区间
            foreach ($allUserConfig as $configedUserId => $config) {
                if (isset($config[$this->warehouse_id])) {
                    if (
                        $this->container_id >= $config[$this->warehouse_id]['start']
                        && $this->container_id <= $config[$this->warehouse_id]['end']
                    ) {
                        throw new LogicException("不能上架到密集区{$this->container_id},密集区{$config[$this->warehouse_id]['start']}-{$config[$this->warehouse_id]['end']}为用户{$configedUserId}专用");
                    }
                }
            }
        }
        return true;
    }
}
