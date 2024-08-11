<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTask;
use App\Observers\UserDisableObserver;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Inventory\Manager\BulkScatteredPutAwayManager;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\Lock\SimpleRoughLock;
use App\Services\Notify\Feishu;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int|null $commodity_id
 * @property int|string $containerId
 * @property bool $is_transport
 * @property Collection|null $storageBoxes
 */
class BulkWarehouseStorage extends Storage implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    // 设置表名
    protected $table = 'v2_warehouses_storages';

    protected $fillable = [
        'id',
        'container_id',
        'warehouse_id',
        'data_type',
        'commodity_id',
        'user_id',
        'type',
        'source',
        'storage_area',
        'release_at',
        'maxcount',
        'is_full',
        'lock_count',
        'take_batch_id',
        'take_batch_time',
        'numeric_container_id',
        'created_at',
        'updated_at',
        'deleted_at',
        'letter_container_id',
        'container_type',
        'allow_type',
        'is_transport',
    ];

    protected $appends = [
        'total_mounted_count',
        'join_container_id',
        'can_count',
    ];

    private $changedStorages = []; //用于缓存变动的储位，static::outbound 函数用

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
    // 大宗弃置
    public const SOURCE_BULK_COMMODITY_DISCARD = 'bulk-commodity-discard';
    // 大宗退仓入库删除
    public const SOURCE_RETURN_PLAN_DELETE = 'return-plan-delete';
    // 退仓入库异常货物
    public const CHANGE_METHOD_RETURN_PLAN_ERROR = 'return-plan-error';
    //退仓入库异常货物认领
    public const CHANGE_METHOD_RETURN_PLAN_ERROR_CLAIM = 'error-commodity-matched';

    // 允许的操作方式
    public const ALLOW_TYPE_ALL = 'all';
    public const ALLOW_TYPE_PUTAWAY = 'putaway';
    public const ALLOW_TYPE_OUTBOUND = 'outbound';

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

    public static function getFilters()
    {
        return [
            AppModel::warehouseFilter(),
            [
                'type' => 'text',
                'name' => 'user_id',
                'label' => 'user_id',
            ],
            [
                'type' => 'tag',
                'label' => 'filter.SKU',
                'name' => 'multiSkuOrBarCode',
                'validations' => [
                    'isAlphanumericDash' => true
                ]
            ],
            [
                'type' => 'text',
                'label' => '储位id',
                'name' => 'container_id',
                'validations' => [
                    'isAlphanumeric' => true
                ]
            ],
            [
                'type' => 'text',
                'label' => 'tracking_no',
                'name' => 'tracking',
                'validations' => [
                    'isAlphanumericDashSpace' => true
                ]
            ],
        ];
    }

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
            Feishu::sendNotifyText('【大宗储位】' . $this->id . '找不到该储位历史记录', Feishu::LEVEL_WARN, [
                Feishu::TAG_STORAGE,
            ]);
            throw new InventoryException('[' . $this->id . ']找不到该储位历史记录');
        }

        if (count($histories) > 1) {
            $content = '【大宗储位】' . $this->id . '；操作储位时发现储位未释放的历史记录不止1条';
            Feishu::sendNotifyText(Helper::sendNorm($this, $content), Feishu::LEVEL_WARN, [
                Feishu::TAG_STORAGE,
            ]);
            throw new InventoryException('[' . $this->id . ']未释放的储位历史记录不止1条');
        }

        return array_first($histories);
    }

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class, 'commodity_id');
    }

    public function getCanCountAttribute()
    {
        return $this->getStashCount();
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

    /**
     * 尝试释放储位
     */
    public function tryRelease($from = null)
    {
        Helper::writeLog('storage_release', "bulk_storage_try_release {$this->id},  {$this->containerId} , {$this->commodity_id} {$from}");

        // 之所以尝试在这里释放箱子，是因为接下来就有判断，如果箱子还存在，储位则不释放
        // 那么就需要在调用此函数之前，确保箱子已经释放了，否则储位会释放不了
        // 所以这里 尝试释放储位的箱子，这样避免在外部需要先释放箱子，再释放储位
        $this->storageBoxes->each(function ($box) {
            $box->tryRelease();
        });

        // 如果有箱子还未释放，不释放储位
        if ($this->storageBoxes()->count() > 0) {
            Helper::writeLog('storage_release', "box Count: {$this->storageBoxes()->count()}, return ");
            return;
        }

        // 之所以加上 user_id !== null，是因为储位3.0拆分时，没有填充这个字段，如果后面确定不会出现这种情况，可以去掉
        if ($this->currentHistory()->user_id != $this->user_id && $this->user_id !== null) {
            Helper::writeLog('storage_release', "储位历史记录当前占用用户与储位占用用户不一致, {$this->currentHistory()->user_id} != {$this->user_id}");
            throw new InventoryException('[' . $this->currentHistory()->id . ']储位历史记录当前占用用户与储位占用用户不一致');
        }


        $commodityId = $this->commodity_id;
        // 如果是流通区，且存在未释放的密集区储位，不释放
        // 但是在转移的情况下，即使存在密集区储位，也应当释放
        if ($this->storage_area == Warehouse::AREA_RACK && !in_array($from, [WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER, WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER])) {
            $exists = BulkWarehouseStorage::where('warehouse_id', $this->warehouse_id)
                ->where('storage_area', Warehouse::AREA_STACK)
                ->where('commodity_id', $this->commodity_id)
                ->exists();
            if ($exists) {
                Helper::writeLog('storage_release', "当前储位为流通区储位，且存在密集区储位，不释放");
                return;
            }
        }

        // 是否可以释放，检查锁
        self::lockStorageOccupyRelease($this->id);

        // 释放储位
        $this->user_id = null;
        $this->source = null;
        $this->take_batch_id = null;
        $this->take_batch_time = null;
        $this->is_transport = false; // 去掉转运标识
        $this->commodity_id = null;
        $this->maxcount = 0;
        $this->save();

        // 保存储位占用历史
        $this->currentHistory()->update([
            'released_at' => Carbon::now(),
        ]);

        // 如果当前为释放密集区，释放完成后，要看一下，对应的流通区空了，那么释放掉
        // 但是需要例外： 补货的情况下，也许流通区是空的了，然后补货可能会把密集区库存释放掉，从而释放密集区储位。
        // 如果这时候再释放流通区储位，则库存无法安放，抛出异常。 所以下面需要排除补货的情况
        // 从密集区跨区域转移到流通区，也不能释放，否则库存无法安放
        if (
            $this->storage_area == Warehouse::AREA_STACK && !in_array($from, [
                WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER,
            ])
        ) {
            $containerRack = BulkWarehouseStorage::where('warehouse_id', $this->warehouse_id)
                ->where('storage_area', Warehouse::AREA_RACK)
                ->where('commodity_id', $commodityId)
                ->first();
            if ($containerRack && $containerRack->getTotalMountedCountAttribute() == 0) {
                Helper::writeLog('storage_release', "当前储位为密集区，且流通区占据的储位空了，也将释放");
                $containerRack->tryRelease();
            }
        }
    }

    /**
     * 新占据一个储位的时候，创建一个箱子并且返回
     * @return BulkStorageBox
     */
    public function createOrFindStorageBox($isNewStorage)
    {
        // 首先判断需要创建箱子还是查找已有箱子
        if ($isNewStorage) {
            // 创建箱子, 需要用到的参数 储位表都有，开始创建对应箱子
            $model = new BulkStorageBox();
            $model->container_id = $this->id;
            $model->storage_area = $this->storage_area;
            $model->tracking_no = 'commodity-' . $this->commodity_id;
            $model->save();
        } else {
            // 查找对应箱子
            $model = BulkStorageBox::query()->where('container_id', $this->id)->orderBy('id', 'desc')->first();
            if (empty($model)) {
                $content = '大宗上架获取储位箱子出错！没找到箱子，储位数据为：' . json_encode($this);
                Feishu::sendNotifyText(Helper::sendNorm($this, $content), Feishu::LEVEL_ERROR, [
                    Feishu::TAG_STORAGE
                ]);
                throw new LogicException('获取储位箱子出了点问题，请稍后重试');
            }
        }

        return $model;
    }

    public function createWarehouseStorageCommodity($count, $changeMethod, $storageArea, $storageBox, $storageBatch, $now, $commodityId, $putOnAt = null, $nextPaidAt = null)
    {
        if ($count == 0) {
            throw new LogicException("try to add zero items in warehouse storage.");
        }

        return BulkStorageBoxItem::create([
            'storage_area' => $storageArea,
            'container_id' => $this->container_id,
            'mounted_count' => $count,
            'put_on_at' => $putOnAt == null ? $now : $putOnAt,
            'warehouse_id' => $this->warehouse_id,
            'source' => $changeMethod,
            'count' => $count,
            'commodity_id' => $commodityId,
            'user_id' => $storageBox->container->user_id,
            'box_id' => $storageBox->id,
            'storage_batch_id' => $storageBatch->id,
            'next_paid_at' => $nextPaidAt,
        ]);
    }

    public static function newTryHold($commodityId, $warehouseId, $count = 0, $containerId = null, $storageArea = null, $containerType = null, $isTransport = false, $userId = null)
    {
        $isNewStorage = false;
        if ($count == 0) {
            throw new InventoryException('货物数量为0, 不占用储位');
        }

        if (is_null($storageArea)) {
            throw new InventoryException('上架中，缺少上架区域字段');
        }

        // 拿取需要上架的储位
        $container = self::query()
            ->withoutGlobalScope(DataTypeScope::class)
            ->where('container_id', $containerId)
            ->where('storage_area', $storageArea)
            ->where('warehouse_id', $warehouseId)
            ->where('container_type', $containerType)
            ->whereIn('allow_type', ['all', 'putaway'])
            ->orderBy('id', 'desc')
            ->first();

        if (empty($container)) {
            throw new InventoryException('系统中未查找到需要上架的储位');
        }

        if (is_null($container->commodity_id)) {
            // 占据储位， 检查锁
            self::lockStorageOccupyRelease($container->id);
            $isNewStorage = true;
        }

        $container->is_transport = $isTransport;
        $container->commodity_id = $commodityId;
        $container->user_id = $userId;
        $container->data_type = 'bulk_commodity';
        $container->save();

        return [$container, $isNewStorage];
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
        $selectSpecific1 = $useOtherAttributeName ? 'v2_warehouses_storages.container_id as storage_container_id' : 'v2_warehouses_storages.container_id';

        // 这里需要返回一个拼接 container_id 和 letter_container_id 的字段 join_container_id
        $query = BulkStorageBoxItem::query()
            ->join('v2_warehouses_storage_boxes', 'v2_warehouses_storage_box_commodities.box_id', '=', 'v2_warehouses_storage_boxes.id')
            ->join('v2_warehouses_storages', 'v2_warehouses_storage_boxes.container_id', '=', 'v2_warehouses_storages.id')
            ->select(
                'v2_warehouses_storage_box_commodities.*',
                $selectSpecific1,
                DB::raw(<<<EOF
                    CASE
                        WHEN v2_warehouses_storages.letter_container_id IS NOT NULL
                        THEN CONCAT(v2_warehouses_storages.letter_container_id, '(', v2_warehouses_storages.container_id, ')')
                        ELSE v2_warehouses_storages.container_id
                    END AS join_container_id
                EOF),
                'v2_warehouses_storages.source',
                'v2_warehouses_storage_boxes.tracking_no as box_tracking_no'
            )
            ->where('v2_warehouses_storages.warehouse_id', $warehouseId)
            ->where('v2_warehouses_storage_box_commodities.commodity_id', $commodityId);
//            ->orderBy('v2_warehouses_storages.numeric_container_id', 'asc');

        if ($ignoreMountedEmpty === false) {
            // 默认只从该产品还有库存的储位批次中，按先进先出原则取
            $query = $query->where('mounted_count', '>', 0)->orderBy('v2_warehouses_storage_box_commodities.put_on_at', 'asc');
        } else {
            // 强制忽略该产品是否有库存，取最后一次上架的批次
            $query = $query->orderBy('v2_warehouses_storage_box_commodities.put_on_at', 'desc');
        }


        // 提拣货物最后更新时间必须早于该订单最早可打印拣货单的时间
        if ($pickBefore) {
            $query = $query->where('v2_warehouses_storage_box_commodities.created_at', '<=', $pickBefore);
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
                        ->where(function (Builder $_query) use ($boxType) {
                            $_query->whereIn('type', $boxType)
                                ->orWhereNull('type');
                        });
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
            ->whereHas('box.container', function (Builder $query) use ($truckType) {
                return $query->whereIn('type', $truckType)
                    ->orWhereNull('type');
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

        $containerQuery = BulkWarehouseStorage::query();
        // 未指定储位id时，增加其他查询条件
        if (!$box->getContainerId()) {
            $containerQuery->where('warehouse_id', $warehouseId)
                ->whereIn('type', [$storageType, null]);
        }
        $containerQuery->orderBy('numeric_container_id', 'asc');

        // 每次分配都获取一个新的储位
        if (BulkWarehouseBox::shouldAlwaysAllocateNewContainer($storageType)) {
            $container = $containerQuery->whereNull('user_id')->first();
        } else {
            $existsContainerQuery = clone $containerQuery;
            $existsContainerQuery = $existsContainerQuery
                ->where('user_id', $userId);

            // 不是大宗零星上架时按 source 查询
            if ($source != self::SOURCE_SCATTERED_PUT_AWAY) {
                $existsContainerQuery->where('source', $source);
            }

            // 如果指定了储位加上储位查询条件
            if ($box->getContainerId()) {
                $existsContainerQuery->where('id', $box->getContainerId());
            }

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
            } elseif ($source == self::SOURCE_SCATTERED_PUT_AWAY && $box->getContainerId()) {
                // 指定储位的大宗零星上架没限制继续查询
                $existsContainer = $existsContainerQuery
                    ->first();
            }
            $container = $existsContainer ?? $containerQuery->whereNull('user_id')
                ->first();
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
        $putOnAt = $storageBatch->put_at ?? null; //上架时间
        $storageBox = null;

        // 退仓占用的储位，同一个tracking可以继续往里填充货物（如异常货物上架时）
        // 往已有的箱子里装填货物
        if ($box->sourceFrom() == self::SOURCE_RETURN_PLAN_ENTRY) {
            $storageBox = BulkStorageBox::query()
                ->where('tracking_no', $box->trackingNumber())
                ->first();

            if ($storageBox) {
                $container = $storageBox->container;
                // Tracking 已存在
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

            // 指定储位的零星上架查询对应的 BulkStorageBox 直接处理
            if ($box->getContainerId() && self::SOURCE_SCATTERED_PUT_AWAY == $box->sourceFrom()) {
                /** @var BulkStorageBox $storageBox */
                $storageBox = $container->storageBoxes()->find($box->getMeta('boxId'));
            } else {
                /** @var BulkStorageBox $storageBox */
                $storageBox = $container->storageBoxes()->create([
                    'tracking_no' => $box->trackingNumber(),
                    'boxId' => $box->getMeta('boxId'),
                ]);
            }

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

            // 统计新建的 BulkStorageBoxItem 方便确定更新哪一个批次到储位的 take_batch_id
            $createdBoxItems = [];
            foreach ($box->items() as $boxItem) {
                if ($storageBatch && !$storageBatch->exists) {
                    $storageBatch->save();
                }

                // 指定储位的零星上架查询对应的 BulkStorageBoxItem 进行更新，并跳过后续处理
                if ($box->getContainerId() && self::SOURCE_SCATTERED_PUT_AWAY == $box->sourceFrom()) {
                    $putOnItem = $storageBox->items()
                        ->where([
                            'commodity_id' => $boxItem['commodity_id']
                        ])
                        ->where('mounted_count', '>', 0)
                        ->orderBy('put_on_at', 'desc')
                        ->first();

                    $putOnItem->count += $boxItem['count'];
                    $putOnItem->mounted_count += $boxItem['count'];
                    $putOnItem->save();
                    continue;
                }

                $createdBoxItem = $storageBox->items()->create([
                    'commodity_id' => $boxItem['commodity_id'],
                    'commodity_type' => BulkCommodity::class,
                    'mounted_count' => $boxItem['count'],
                    'count' => $boxItem['count'],
                    'put_on_at' => $putOnAt,
                    'storage_batch_id' => $storageBatch->id,
                ]);
                $createdBoxItems[] = $createdBoxItem;

                // 新建上架商品批次记录
                BulkWarehousesPutCommodityBatch::tryGenerate($storageBatch, $createdBoxItem);
            }

            // 更新储位的 take_time_id 和 take_batch_id
            if (!empty($createdBoxItems)) {
                $container->take_batch_id = $createdBoxItems[0]->id;
                $container->take_batch_time = $createdBoxItems[0]->put_on_at;
                $container->save();
            }
        }

        // 尝试占用储位
        // 不是指定储位的零星上架时才尝试占用储位
        if (!($box->getContainerId() && self::SOURCE_SCATTERED_PUT_AWAY == $box->sourceFrom())) {
            $container->tryHold($box->userId(), $box->sourceFrom());
        }

        // 上架所分配的储位ID
        return $container;
    }

    /**
     * @deprecated 之前的大宗出库方法，储位3.0之后已经不适用了。
     * 储位3.0分转运和非转运，转运的话需要
     *
     */
//    public static function outbound($commodityId, $warehouseId, $needCount, $isTransport = false, $entryBoxIds = null, $containerId = null, $sourceFrom = null, $boxId = null)
//    {
//        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING);
//
//        $commodity = BulkCommodity::find($commodityId);
//        if (!$commodity) {
//            throw new InventoryException(__('exceptions.commodity-not-found', ['commodityId' => $commodityId]));
//        }
//
//        $mountedTotalCount = 0;
//
//        // 指定储位的零星下架查询对应的 BulkStorageBoxItem 进行处理
//        if ($containerId && self::SOURCE_SCATTERED_PUT_AWAY == $sourceFrom) {
//            $items = BulkStorageBoxItem::query()
//                ->where([
//                    'commodity_id' => $commodity->id
//                ])
//                ->with([
//                    'box',
//                    'box.container'
//                ])
//                ->where('mounted_count', '>', 0)
//                ->orderBy('put_on_at', 'asc')->get() //因为先进先出的原则，先从最老的批次扣减
//                ->filter(function ($item) use ($containerId) {
//                    return $item->container()->id == $containerId;
//                });
//        } elseif (!$containerId && self::SOURCE_SCATTERED_PUT_AWAY == $sourceFrom) {
//            // 未指定储位的零星下架
//            $items = BulkStorageBoxItem::where([
//                'commodity_id' => $commodity->id,
//            ])->where('mounted_count', '>', 0)
//                ->with(['box', 'box.container'])
//                ->orderBy('put_on_at', 'desc')
//                ->get()->filter(function ($item) use ($warehouseId) {
//                    if ($item->container()->warehouse_id != $warehouseId) {
//                        return false;
//                    }
//                    //只能上下架到非转运头程 或 小转大来源 的储位 或者退仓储位
//                    return $item->container()->source == BulkWarehouseStorage::SOURCE_FROM_COMMODITY ||
//                        (in_array($item->container()->type, [BulkWarehouseStorage::TYPE_BOX, BulkWarehouseStorage::TYPE_TRUCK])
//                            && $item->container()->source == BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY) ||
//                        $item->container()->source == BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY || $item->container()->source == BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY;
//                });
//        } elseif ($boxId && self::SOURCE_RETURN_PLAN_DELETE == $sourceFrom) {
//            // 指定 boxId 的大宗退仓库入库删除
//            $items = BulkStorageBoxItem::query()
//                ->where([
//                    'commodity_id' => $commodity->id,
//                    'box_id' => $boxId
//                ])
//                ->with([
//                    'box',
//                    'box.container'
//                ])
//                ->where('mounted_count', '>', 0)
//                ->orderBy('put_on_at', 'asc')->get(); //因为先进先出的原则，先从最老的批次扣减
//        } else {
//            $items = self::getOrderedContainers($commodityId, $warehouseId, $isTransport, $entryBoxIds);
//        }
//
//        foreach ($items as $item) {
//            $mountedTotalCount += $item->mounted_count;
//        }
//
//        if ($needCount > $mountedTotalCount) {
//            throw new InventoryException(__('exceptions.out-of-stock', ['SKU' => $commodity->SKU, 'needCount' => $needCount, 'totalCount' => $mountedTotalCount]));
//        }
//
//        $remainNeedCount = $needCount;
//        $cache = new self();
//        \DB::transaction(function () use (&$cache, $warehouseId, $items, $remainNeedCount, $sourceFrom) {
//            foreach ($items as $item) {
//                $logBuilder = new BulkWarehouseStorageOutboundLogBuilder();
//                $logBuilder->setWarehouseId($warehouseId);
//                $logBuilder->setRemainNeedCount($remainNeedCount);
//                $logBuilder->saveLog($item);
//
//                // 该位置扣完之后还缺多少
//                $itemRemainCount = $item->mounted_count - $remainNeedCount;
//
//                $box = $item->box;
//
//                /** @var BulkWarehouseStorage $container */
//                $container = self::find($box->container_id); // 储位表主键
//
//                // 满足扣减条件
//                if ($itemRemainCount >= 0) {
//                    $cache->cacheChangedStorage(
//                        $container->id,
//                        $container->container_id,
//                        $container->warehouse_id,
//                        $box->tracking_no,
//                        $remainNeedCount,
//                        $box->id,
//                        $item->id
//                    );
//
//                    $item->mounted_count -= $remainNeedCount;
//                    $item->save();
//
//                    // 尝试释放tracking和container
//                    if ($itemRemainCount == 0) {
//                        $box->tryRelease();
//                    }
//                    $container->tryRelease();
//
//                    // 大宗总弃置增加对应的弃置记录
//                    if (self::SOURCE_BULK_COMMODITY_DISCARD == $sourceFrom) {
//                        BulkCommodityDiscardRecord::create([
//                            'entry_id' => BulkCommodityDiscardRecord::createEntryId(
//                                $item->commodity->user_id
//                            ),
//                            'user_id' => $item->commodity->user_id,
//                            'barCode' => $item->commodity->barCode,
//                            'warehouse_id' => $warehouseId,
//                            'container_id' => $container->id,
//                            'container' => $container->container_id,
//                            'tracking' => $box->tracking_no,
//                            'number' => $remainNeedCount,
//                        ]);
//                    }
//
//                    break;
//                } else {
//                    $realDeduceCount = $remainNeedCount - -$itemRemainCount;
//                    $remainNeedCount = -$itemRemainCount;
//
//                    $cache->cacheChangedStorage(
//                        $container->id,
//                        $container->container_id,
//                        $container->warehouse_id,
//                        $box->tracking_no,
//                        $item->mounted_count,
//                        $box->id,
//                        $item->id
//                    );
//
//                    // 扣完当前位置
//                    $item->mounted_count = 0;
//                    $item->save();
//
//                    // 尝试释放tracking和container
//                    $box->tryRelease();
//                    $container->tryRelease();
//
//                    // 大宗总弃置增加对应的弃置记录
//                    if (self::SOURCE_BULK_COMMODITY_DISCARD == $sourceFrom) {
//                        BulkCommodityDiscardRecord::create([
//                            'entry_id' => BulkCommodityDiscardRecord::createEntryId(
//                                $item->commodity->user_id
//                            ),
//                            'user_id' => $item->commodity->user_id,
//                            'barCode' => $item->commodity->barCode,
//                            'warehouse_id' => $warehouseId,
//                            'container_id' => $container->id,
//                            'container' => $container->container_id,
//                            'tracking' => $box->tracking_no,
//                            'number' => $realDeduceCount,
//                        ]);
//                    }
//
//                    continue;
//                }
//            }
//        });
//
//        // 出库所使用的储位ID数组
//        return $cache->changedStorages;
//    }

    public static function scatterPutawayWithNewContainer($commodityId, $warehouseId, $addCount, $logMeta)
    {
        try {
            $commodity = BulkCommodity::findOrFail($commodityId);
            $warehouse = Warehouse::findOrFail($warehouseId);

            \DB::transaction(function () use ($commodity, $warehouse, $addCount, $logMeta) {

                $putOnAt = Carbon::now();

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
                $bulkWarehouseBox->setMeta('commodity', $commodity);

                $inventoryManager = new BulkScatteredPutAwayManager($bulkWarehouseBox);
                $logMeta['storageBatch'] = $storageBatch->id;
                $inventoryManager->setMeta($logMeta);
                $inventoryManager->doInventory();
            });
        } catch (\Exception $e) {
            throw $e;
        }
    }

    public function cacheChangedStorage($containerID, $container, $warehouseID, $tracking, $count, $boxId = null, $itemId = null)
    {
        $key = "{$containerID}-{$container}-{$warehouseID}-{$tracking}";
        if (isset($this->changedStorages[$key])) {
            $this->changedStorages[$key]['count'] += $count;
        } else {
            $this->changedStorages[$key] = [
                'container_id' => $containerID,
                'container' => $container,
                'warehouse_id' => $warehouseID,
                'tracking' => $tracking,
                'count' => $count,
                'boxId' => $boxId,
                'itemId' => $itemId,
            ];
        }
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
        self::observe(CreateDataTypeObserver::class);
        self::observe(UserDisableObserver::class);
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new DataTypeScope());
    }

    /**
     * @return array
     * 给定一批商品id 和 仓库id
     * 统计这些品在某仓库，不同类型的库存，包含：在库总数、头程上架数、小包转存数、退仓数、转运数 和 非转运数
     */
    public static function getCountGroupByType($commodityIds, $warehouseId)
    {
        $storagesByCommodity = self::query()
            ->join('v2_warehouses_storage_boxes', 'v2_warehouses_storage_boxes.container_id', '=', 'v2_warehouses_storages.id')
            ->join('v2_warehouses_storage_box_commodities', 'v2_warehouses_storage_box_commodities.box_id', '=', 'v2_warehouses_storage_boxes.id')
            ->join('v2_commodity_warehouses', 'v2_warehouses_storage_box_commodities.commodity_id', '=', 'v2_commodity_warehouses.commodity_id')
            ->where('v2_warehouses_storage_boxes.deleted_at', null)
            ->whereIn('v2_warehouses_storage_box_commodities.commodity_id', $commodityIds)
            ->where('v2_warehouses_storages.warehouse_id', $warehouseId)
            ->where('v2_warehouses_storage_box_commodities.mounted_count', '>', 0)
            ->where('v2_commodity_warehouses.warehouse_id', $warehouseId)
            ->get()
            ->groupBy('commodity_id');

        $result = [];
        foreach ($commodityIds as $commodityId) {
            $commodityStorages = $storagesByCommodity->get($commodityId);

            // 如果没有库存，各项直接返回0
            if (!$commodityStorages) {
                $result[$commodityId] = [
                    'bulk_warehouse_entry' => 0,
                    'from_commodity' => 0,
                    'return_plan_entry' => 0,
                    'total' => 0,
                    'sorting_count' => 0,
                    'transport' => 0,
                    'non_transport' => 0,
                    'non_transport_available' => 0,
                ];
                continue;
            }

            $total = $commodityStorages->sum('mounted_count');
            // 获得各个来源的数量，默认为0
            $inStockCountDetail = array_merge([
                'bulk_warehouse_entry' => 0,
                'from_commodity' => 0,
                'return_plan_entry' => 0,
                'total' => $total,
                'sorting_count' => $commodityStorages->first() ? $commodityStorages->first()->sorting_count : 0,/** @phpstan-ignore-line */
            ], $commodityStorages->groupBy('source')->map(function ($item) {
                return $item->sum('mounted_count');
            })->toArray());
            // 转运库存 和 非转运库存
            $inStockCountDetail['transport'] = $commodityStorages->filter(function ($item) {
                return $item->is_transport;
            })->sum('mounted_count');
            $inStockCountDetail['non_transport'] = $commodityStorages->filter(function ($item) {
                return !$item->is_transport;
            })->sum('mounted_count');
            $inStockCountDetail['non_transport_available'] = $inStockCountDetail['non_transport'] - $inStockCountDetail['sorting_count'];
            $result[$commodityId] = $inStockCountDetail;
        }
        return $result;
    }

    /**
     * 大宗储位获取拼接的储位编号
     * @return string
     */
    public function getJoinContainerIdAttribute()
    {
        if ('bulk_commodity' == $this->data_type) {
            return $this->letter_container_id ? $this->letter_container_id . '(' . $this->container_id . ')' : $this->container_id;
        }

        return $this->container_id;
    }

    /**
     * 非转运关联BulkStorageBoxItem
     * 转运不能走此函数关联
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function storageCommodity()
    {
        return $this->hasMany(BulkStorageBoxItem::class, 'container_id', 'container_id')
            ->withoutGlobalScope(DataTypeScope::class)
            ->where('warehouse_id', $this->warehouse_id)
            ->where('storage_area', $this->storage_area)
            ->orderBy("put_on_at", "asc");
    }

    public function getTotalMountedCountAttribute()
    {
        return $this->storageCommodity()->sum('mounted_count');
    }

    public function exclusiveLock()
    {
        // 仅查询机器人上架时产生的排他锁
        return WarehouseStoragePutawayHoldLog::query()
            ->where('source_type', StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY)
            ->where('warehouse_id', $this->warehouse_id)
            ->where('container_id', $this->container_id)
            ->where('storage_area', $this->storage_area)
            ->whereNull('released_at');
    }

    /**
     * 检查是否有(机器人上架)排他锁
     */
    public function isLocked()
    {
        return $this->exclusiveLock()->count() > 0;
    }

    /**
     * 储位当前容量状态
     * @return string 容量状态：full 储位已满， not_full 储位未满， empty 储位为空
     */
    public function getCapacityStatus(): string
    {
        //转运储位直接判断
        if ($this->is_transport) {
            return $this->is_full ? WarehousesStorage::CAPACITY_STATUS_FULL : WarehousesStorage::CAPACITY_STATUS_NOT_FULL;
        }
        // 拿取自身最大容量
        $maxcount = $this->maxcount;
        // 获取对应批次占据的数量
        $totalMountedCount = $this->total_mounted_count;
        $residue = $maxcount - $totalMountedCount;

        if ($totalMountedCount == 0 && $maxcount == 0) {
            // 同时都为0，这返回储位为空
            return WarehousesStorage::CAPACITY_STATUS_EMPTY;
        }
        if ($residue > 0) {
            // 未满
            return WarehousesStorage::CAPACITY_STATUS_NOT_FULL;
        }
        if ($residue == 0) {
            // 已满
            return WarehousesStorage::CAPACITY_STATUS_FULL;
        }
        return WarehousesStorage::CAPACITY_STATUS_OVERSHOOT;
    }


    /**
     * 查看储位是否未满
     * @return bool true 储位未满，  false 储位已满
     */
    public function isNotFull(): bool
    {
        return in_array($this->getCapacityStatus(), [
            WarehousesStorage::CAPACITY_STATUS_NOT_FULL,
            WarehousesStorage::CAPACITY_STATUS_EMPTY,
        ]);
    }

    /**
     * 获取储位可继续存放数量
     * @return int
     */
    public function getStashCount(): int
    {
        // 如果是转运储位则根据 是否放满来判断可以继续存放的数量
        if ($this->is_transport) {
            return !$this->is_full ? 1 : 0;
        }
        // 拿取自身最大容量
        $maxcount = $this->maxcount;
        // 获取对应批次占据的数量
        $totalMountedCount = $this->total_mounted_count;
        return $maxcount - $totalMountedCount >= 0 ? $maxcount - $totalMountedCount : 0;
    }

    /**
     * 获得商品转移推荐储位
     * 返回数组
     */
    public static function getCommodityTransferContainer($commodityId, $warehouseId, $storageArea, $fromContainer, $type)
    {
        Helper::writeLog('bulktransfer', "start:");
        Helper::writeLog('bulktransfer', "commodity: $commodityId,
            warehouse: $warehouseId, storageArea: $storageArea ");
        Helper::writeLog('bulktransfer', $fromContainer);
        $count = $fromContainer->total_mounted_count;
        if ($count == 0) {
            Helper::writeLog('bulktransfer', "count is 0");
            $commodity = BulkCommodity::find($commodityId);
            throw new InventoryException("商品：{$commodity->barCode} 可用库存已为0，无法转移");
        }
        $recommendContainers = [];
        // 流通区推荐一个，可以放下当前库存的储位
        if ($storageArea == Warehouse::AREA_RACK) {
            $container = null;
            // 如果是跨区域转移到流通区，那么先看该商品有无占据流通区储位
            if ($type == WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER) {
                $container = self::where('warehouse_id', $warehouseId)
                    ->withoutGlobalScope(DataTypeScope::class)->withoutGlobalScope(DataTypeScope::class)
                    ->where('storage_area', Warehouse::AREA_RACK)
                    ->where('commodity_id', $commodityId)
                    ->whereIn('allow_type', [self::ALLOW_TYPE_ALL, self::ALLOW_TYPE_PUTAWAY]) // 不能转移到历史储位上
                    ->orderBy('container_id', 'asc')
                    ->first();
            }
            if (!$container) {
                $container = self::where('warehouse_id', $warehouseId)
                    ->withoutGlobalScope(DataTypeScope::class)
                    ->where('storage_area', Warehouse::AREA_RACK)
                    ->whereIn('allow_type', [self::ALLOW_TYPE_ALL, self::ALLOW_TYPE_PUTAWAY]) // 不能转移到历史储位上
                    ->where('commodity_id', null)
                    ->orderBy('container_id', 'asc')
                    ->first();
            }
            Helper::writeLog('bulktransfer', "get container");
            Helper::writeLog('bulktransfer', $container);
            if (!$container) {
                throw new LogicException("无可用储位");
            }
            $recommendContainers[] = $container;
        } elseif ($storageArea == Warehouse::AREA_STACK) {
            // 先找这个商品当前占据的密集区储位，把能够放下的储位都找出来
            $stackContainers = self::where('warehouse_id', $warehouseId)
                ->withoutGlobalScope(DataTypeScope::class)
                ->where('storage_area', Warehouse::AREA_STACK)
                ->where('commodity_id', $commodityId)
                ->whereIn('allow_type', [self::ALLOW_TYPE_ALL, self::ALLOW_TYPE_PUTAWAY]) // 不能转移到历史储位上
                ->where('id', '!=', $fromContainer->id) //排除自身
                ->orderBy('maxcount', 'desc') // 按照容量排序
                ->get();
            // 只需要能放下库存的储位
            foreach ($stackContainers as $container) {
                if ($container->maxcount >= (int)$container->total_mounted_count + (int)$count) {
                    $recommendContainers[] = $container;
                }
            }
            Helper::writeLog('bulktransfer', "get containers");
            Helper::writeLog('bulktransfer', $recommendContainers);
            if (count($recommendContainers) == 0) { // 如果已有储位放不下，则推荐一个空储位
                $container = self::where('warehouse_id', $warehouseId)
                    ->withoutGlobalScope(DataTypeScope::class)
                    ->where('storage_area', Warehouse::AREA_STACK)
                    ->whereIn('allow_type', [self::ALLOW_TYPE_ALL, self::ALLOW_TYPE_PUTAWAY]) // 不能转移到历史储位上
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
}
