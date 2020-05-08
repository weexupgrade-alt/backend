<?php

namespace App;

use App\Exceptions\InventoryException;
use Illuminate\Support\Arr;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Redis;
use OwenIt\Auditing\Contracts\Auditable;
use Carbon\Carbon;
use App\BulkCommodity;

class BulkStorageCache
{
    private $changedStorages = [];

    public function result()
    {
        return $this->changedStorages;
    }

    public function cacheChangedStorage(
        $containerID,
        $warehouseID,
        $tracking,
        $count
    ) {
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
                $storage['warehouse_id'] == $warehouseID &&
                $storage['tracking'] == $tracking
            ) {
                $found = $key;
            }
        }

        if (is_null($found)) {
            $this->changedStorages[] = [
                'container_id' => $containerID,
                'warehouse_id' => $warehouseID,
                'tracking' => $tracking,
                'count' => $count,
            ];
            return;
        }

        $this->changedStorages[$found]['count'] += $count;
    }
}

/**
 * App\BulkWarehouseStorage
 *
 * @property string $container_id
 * @property int|null $user_id
 * @property string|null $type
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $warehouse_id
 * @property int $id
 * @property string|null $source
 * @property int|null $numeric_container_id
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ReturnPlanEntryBox[] $boxes
 * @property-read int|null $boxes_count
 * @property-read \App\BulkStorageHistory $currentHistory
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkStorageHistory[] $histories
 * @property-read int|null $histories_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ModelLog[] $logs
 * @property-read int|null $logs_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkStorageBox[] $storageBoxes
 * @property-read int|null $storage_boxes_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseStorage newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseStorage newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseStorage query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseStorage whereContainerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseStorage whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseStorage whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseStorage whereNumericContainerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseStorage whereSource($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseStorage whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseStorage whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseStorage whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseStorage whereWarehouseId($value)
 * @mixin \Eloquent
 */
class BulkWarehouseStorage extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    // 装箱批次
    const TYPE_BOX = 'box';
    // 卡车批次
    const TYPE_TRUCK = 'truck';

    // 退仓计划占用储位
    const SOURCE_RETURN_PLAN_ENTRY = 'return_plan_entry';
    // 大宗头程上架占用储位
    const SOURCE_WAREHOUSE_ENTRY = 'bulk_warehouse_entry';
    // 小包转大宗占用储位
    const SOURCE_FROM_COMMODITY = 'from_commodity';

    // 来源决定出库顺序
    // 小转大，大宗头程，退仓扫描，卡车批次
    public static function outboundOrderBySource()
    {
        return [
            static::SOURCE_FROM_COMMODITY,
            static::SOURCE_WAREHOUSE_ENTRY,
            static::SOURCE_RETURN_PLAN_ENTRY,
        ];
    }

    public function logs()
    {
        return $this->morphMany(ModelLog::class, 'logable');
    }

    public function boxes()
    {
        return $this->hasMany(
            ReturnPlanEntryBox::class,
            'container_id',
            'container_id'
        );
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
        return $this->hasOne(
            BulkStorageHistory::class,
            'container_id',
            'id'
        )->latest();
    }

    // 尝试释放储位
    public function tryRelease()
    {
        if ($this->storageBoxes()->count() > 0) {
            return;
        }

        if ($this->currentHistory->user_id != $this->user_id) {
            throw new InventoryException(
                '储位历史记录当前占用用户与储位占用用户不一致'
            );
        }

        // 释放储位
        $this->user_id = null;
        $this->type = null;
        $this->source = null;
        $this->save();

        // 保存储位占用历史
        $this->currentHistory->update([
            'released_at' => Carbon::now(),
        ]);
    }

    // 尝试占用储位
    public function tryHold($userId, $type, $source)
    {
        if ($this->user_id) {
            return;
        }

        // 保存储位
        $this->user_id = $userId;
        $this->type = $type;
        $this->source = $source;
        $this->save();

        // 保存储位占用历史
        $this->histories()->create([
            'user_id' => $userId,
            'type' => $type,
            'source' => $source,
            'held_at' => Carbon::now(),
        ]);
    }

    public static function allocateContainer(BulkWarehouseBox $box)
    {
        $userId = $box->userId();
        $source = $box->sourceFrom();
        $storageType = $box->storageType();
        $warehouseId = $box->warehouseId();

        $container = null;

        if ($storageType == self::TYPE_TRUCK) {
            // 卡车批次每次都直接分配新储位
            $container = BulkWarehouseStorage::query()
                ->where('warehouse_id', $warehouseId)
                ->where('container_id', 'like', 'TRK%')
                ->whereNull('type')
                ->whereNull('user_id')
                ->orderBy('numeric_container_id', 'asc')
                ->first();
        }

        if ($storageType == self::TYPE_BOX) {
            $containerQuery = BulkWarehouseStorage::query()
                ->where('warehouse_id', $warehouseId)
                ->where('container_id', 'not like', 'TRK%')
                ->where(function ($query) {
                    return $query
                        ->where('type', self::TYPE_BOX)
                        ->orWhereNull('type');
                })
                ->orderBy('numeric_container_id', 'asc');

            $userContainerQuery = clone $containerQuery;
            $userContainerQuery = $userContainerQuery
                ->where('user_id', $userId)
                ->where('source', $source);

            if ($source == self::SOURCE_RETURN_PLAN_ENTRY) {
                // 退仓储位占用 每个储位放置的箱子不超过30个
                $userContainer = $userContainerQuery
                    ->withCount('storageBoxes')
                    ->get()
                    ->filter(function ($container) {
                        return $container->storage_boxes_count < 30;
                    })
                    ->first();
            } elseif ($source == self::SOURCE_FROM_COMMODITY) {
                $commodityId = $box->getMeta('commodity_id');
                // 小包产品转大宗上架 以原小包的体积每个储位最多放2立方米
                $userContainer = $userContainerQuery
                    ->whereHas('storageBoxes.items', function ($query) use (
                        $commodityId
                    ) {
                        return $query->where('commodity_id', $commodityId);
                    })
                    ->get()
                    ->filter(function ($container) {
                        return $container->storageBoxes->reduce(function (
                            $carry,
                            $box
                        ) {
                            return $carry +
                                $box->items->sum(function ($item) {
                                    return $item->mounted_count *
                                        $item->commodity->volume('m');
                                });
                        },
                        0) < 2;
                    })
                    ->first();
            } elseif ($source == self::SOURCE_WAREHOUSE_ENTRY) {
                // 大宗头程上架 每个储位放置的箱子不超过20个
                $tracking = $box->trackingNumber();
                $userContainer = $userContainerQuery
                    ->withCount('storageBoxes')
                    ->whereHas('storageBoxes', function ($query) use (
                        $tracking
                    ) {
                        return $query->where('tracking_no', $tracking);
                    })
                    ->get()
                    ->filter(function ($container) {
                        return $container->storage_boxes_count < 20;
                    })
                    ->first();
            }

            $container =
                $userContainer ??
                $containerQuery->whereNull('user_id')->first();

            Redis::set('new_container_' . $userId, 0);
        }

        if (is_null($container)) {
            throw new InventoryException('没有多余的储位可使用');
        }

        return $container;
    }

    public static function putAway(BulkWarehouseBox $box)
    {
        $storageBox = null;

        // 退仓占用的储位，同一个tracking可以继续往里填充货物（如异常货物上架时）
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

                    $currentItem = $storageBox
                        ->items()
                        ->where('commodity_id', $boxItem['commodity_id'])
                        ->first();

                    // 在新建或已有的 BoxItem 上新增库存数
                    if ($currentItem) {
                        $newItem['mounted_count'] +=
                            $currentItem->mounted_count;
                        $newItem['count'] += $currentItem->count;
                        $currentItem->update($newItem);
                    } else {
                        $storageBox->items()->create($newItem);
                    }
                }
            }
        }

        // 非退仓占用的储位 或 退仓占用的储位，但当前tracking不存在
        // 从可用储位中新分配
        if (!$storageBox) {
            // Tracking不存在，重新分配储位以及新建Box、BoxItem
            $container = self::allocateContainer($box);
            $storageBox = $container->storageBoxes()->create([
                'tracking_no' => $box->trackingNumber(),
            ]);
            foreach ($box->items() as $boxItem) {
                $storageBox->items()->create([
                    'commodity_id' => $boxItem['commodity_id'],
                    'commodity_type' => BulkCommodity::class,
                    'mounted_count' => $boxItem['count'],
                    'count' => $boxItem['count'],
                ]);
            }
        }

        // 尝试占用储位
        $container->tryHold(
            $box->userId(),
            $box->storageType(),
            $box->sourceFrom()
        );

        // 上架所分配的储位ID
        return $container;
    }

    public static function outbound($commodityId, $warehouseId, $needCount)
    {
        $commodity = BulkCommodity::find($commodityId);
        if (!$commodity) {
            throw new InventoryException("不存在的产品[{$commodityId}]");
        }

        $items = $commodity->storagesWithOrderBy($warehouseId);

        $totalCount = 0;

        foreach ($items as $item) {
            $totalCount += $item->mounted_count;
        }

        if ($needCount > $totalCount) {
            throw new InventoryException(
                "库存数量不足[{$needCount}, {$totalCount}]"
            );
        }

        $remainNeedCount = $needCount;
        $cache = new BulkStorageCache();

        \DB::transaction(function () use (
            &$cache,
            $warehouseId,
            $items,
            $remainNeedCount
        ) {
            foreach ($items as $item) {
                // 该位置扣完之后还缺多少
                $itemRemainCount = $item->mounted_count - $remainNeedCount;

                $box = $item->box;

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
                $log->event = 'bulk-storage-change';

                // 满足扣减条件
                if ($itemRemainCount >= 0) {
                    $logMeta['count'] = $remainNeedCount;
                    $log->meta = $logMeta;
                    $container->logs()->save($log);

                    $cache->cacheChangedStorage(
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
                    $log->meta = $logMeta;
                    $container->logs()->save($log);

                    $remainNeedCount = -$itemRemainCount;

                    $cache->cacheChangedStorage(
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
        return $cache->result();
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.bulk-warehouse-storages.full-access",
            $currentWarehouse
        );
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
    }
}
