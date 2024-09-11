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
class BulkWarehouseStorage extends WarehousesStorage implements Auditable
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


    public function bulkWarehouseLogs()
    {
        return $this->morphMany(BulkWarehouseInventoryLog::class, 'logable');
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
}
