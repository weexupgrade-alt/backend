<?php

namespace App\Models;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\Notify\Feishu;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property WarehousesStorageCommodity $batch
 * @property WarehousesStorage $container
 * @property Commodity $commodity
 */
class WarehousesStorageCommoditiesBacklog extends Model implements Auditable
{
    use SoftDeletes;
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use StateMachine;

    protected $appends = [
        'transfer_container_id',
    ];

    protected $fillable = [
        'status',
        'source',
        'source_id',
        'container_id',
        'commodity_id',
        'warehouse_id',
        'batch_id',
        'count',
        'is_location_last_storage',
        'put_on_at',
        'serial_number',
        'warehouses_storages_id',
        'storage_area',
    ];

    protected $casts = [
        'put_on_at' => 'datetime',
    ];

    public static function sourceToName($source)
    {
        $name = "";
        switch ($source) {
            case WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE:
                $name = '大转小';
                break;
            case WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE:
                $name = '小转大';
                break;
            case WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER:
                $name = '跨区域转移';
                break;
            case WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER:
                $name = '同区域转移';
                break;
            case WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER:
                $name = '订单补货';
                break;
            case WarehouseStorageTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER:
                $name = '机器人订单补货';
                break;
            case WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER:
                $name = '流通区补货';
                break;
            case WarehouseStorageTask::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER:
                $name = '机器人流通区补货';
                break;
            case WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE:
                $name = '退仓转小包';
                break;
            case WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY:
                $name = '零星下架';
                break;
            case WarehousesStorageCommoditiesBacklog::SOURCE_ORDER:
                $name = '订单出库';
                break;
            case WarehousesStorageCommoditiesBacklog::SOURCE_COMMODITY_DISCARD:
                $name = '小包弃置';
                break;
            case WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER:
                $name = '大宗非转运订单';
                break;
            case WarehousesStorageCommoditiesBacklog::SOURCE_BULK_COMMODITY_DISCARD:
                $name = '大宗弃置';
                break;
        }
        return $name;
    }

    /**
     * @param $commodityId
     * @param $warehouseId
     * @param $storageArea
     * @param array $inContainerIds 传入的储位id，如果传入，则只从这些储位中选择
     */
    public static function getContainers($commodityId, $warehouseId, $source, $inContainerIds = [])
    {
        $query = self::isBulkTask($source) ? BulkWarehouseStorage::query() : WarehousesStorage::query();
        $query = $query->where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->when(!empty($inContainerIds), function ($query) use ($inContainerIds) {
                $query->whereIn('id', $inContainerIds);
            });

        // 对于小包订单 和 大宗非转运出库单， 根据商品的出库区域来选择下架储位
        if (in_array($source, [ self::SOURCE_ORDER, self::SOURCE_BULK_NON_TRANSPORT_ORDER ])) {
            $storageArea = Commodity::getOutboundAreaStatic($commodityId, $warehouseId);
            $query->where('storage_area', $storageArea);
        } elseif (in_array($source, WarehouseStorageTask::transferSource())) {
            // 不管是大宗 和 小包，对于：出库单补货、出库单机器人补货、手动补货、机器人补货，从密集区下架
            $query->where('storage_area', Warehouse::AREA_STACK);
        }
        $containers = $query
            ->whereNotNull('take_batch_id')
            ->orderBy('take_batch_time', 'asc')
            ->get();
        // 一件代发弃置、零星下架 和 小转大，优先从密集区下架 ，不够再从流通区，这里重新排序，把密集区放前面
        if (self::fromStackAreaFirst($source)) {
            $containers = $containers->sortByDesc(function ($container) {
                return $container->storage_area == Warehouse::AREA_STACK;
            });
        }

        // 针对补货场景，更友好的信息提示：
        if ($containers->isEmpty() && in_array($source, WarehouseStorageTask::transferSource())) {
            $commodity = self::isBulkTask($source) ?  BulkCommodity::find($commodityId) : Commodity::find($commodityId);
            $totalStack = $commodity->totalCountByWarehouse($warehouseId, Warehouse::AREA_STACK);
            $totalBacklog = WarehousesStorageCommoditiesBacklog::where([
                'commodity_id' => $commodityId,
                'warehouse_id' => $warehouseId,
                'status' => WarehousesStorageCommoditiesBacklog::STATUS_DRAFT,
                'storage_area' => Warehouse::AREA_STACK
            ])->sum('count');
            $available = $totalStack - $totalBacklog;
            throw new InventoryException("商品：{$commodity->barCode} 密集区可用库存不足（{$available}）无法继续补货");
        }

        return $containers;
    }

    /**
     * @param mixed $container
     * @param mixed $current
     */
    public static function getNextBatch($container, $current)
    {
        $nextBatches = $container->storageCommodity()
            ->where('mounted_count', '>', 0)
            ->where('put_on_at', '>=', $container->take_batch_time)
            ->where('id', '!=', $current->id)
            ->orderBy('put_on_at', 'asc')
            ->get();
        foreach ($nextBatches as $batch) {
            if ($batch->mounted_count - $batch->backlogsDraft()->sum('count') > 0) {
                return $batch;
            }
        }
        return null;
    }

    public function stateColumn()
    {
        return 'status';
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = [
            self::STATUS_DRAFT,
            self::STATUS_CANCEL,
            self::STATUS_CONFIRM,
        ];
        $events = [
            [
                'name' => 'finish',
                'from' => static::STATUS_DRAFT,
                'to' => static::STATUS_CONFIRM,
                'before' => function () {
                    $this->finish();
                },
                'after' => function () {
                },
            ],
            [
                'name' => 'cancel',
                'from' => static::STATUS_DRAFT,
                'to' => static::STATUS_CANCEL,
                'before' => function () {
                    $this->cancel();
                },
                'after' => function () {
                },
            ],
        ];
        $defaultState = static::STATUS_DRAFT;
        $this->createMachine($states, $defaultState, $events);
    }


    public const STATUS_DRAFT = 'draft';
    public const STATUS_CANCEL = 'cancel';
    public const STATUS_CONFIRM = 'confirm';

    public const SOURCE_ORDER = 'outbound'; // 订单出库

    public const SOURCE_COMMODITY_DISCARD = 'commodity_discard'; // 小包商品弃置
    public const SOURCE_BULK_NON_TRANSPORT_ORDER = 'bulk_non_transport_order'; // 大宗非转运订单
    public const SOURCE_BULK_COMMODITY_DISCARD = 'bulk_commodity_discard'; // 大宗商品弃置

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     *
     * @whj-notice 如果是一个大宗相关的下架方案，那么通过 WarehousesStorage，无法找到查到对应的大宗储位
     *  如果储位合并后，可以通过 WarehousesStorage 读到大宗储位 ，则不用做此判断
     */
    public function container()
    {
        return self::isBulkTask($this->source) ?
            $this->belongsTo(BulkWarehouseStorage::class, 'warehouses_storages_id') :
            $this->belongsTo(WarehousesStorage::class, 'warehouses_storages_id');
    }

    /**
     * @whj-notice 如果是一个大宗相关的下架方案，那么通过 WarehousesStorageCommodity ，无法找到对应的大宗产品批次
     * 如果储位合并后，可以通过 WarehousesStorageCommodity 读到大宗产品批次 ，可以不用做此判断
     */
    public function batch()
    {
        return self::isBulkTask($this->source) ?
            $this->belongsTo(BulkStorageBoxItem::class, 'batch_id') :
            $this->belongsTo(WarehousesStorageCommodity::class, 'batch_id');
    }

    /**
     * @whj-notice 如果是一个大宗相关的下架方案，那么通过 commodity 关联，无法找到对应的大宗商品
     * 日后大宗小包商品合并后，这里可以直接使用 commodity 关联
     */
    public function commodity()
    {
        return self::isBulkTask($this->source) ?
            $this->belongsTo(BulkCommodity::class) :
            $this->belongsTo(Commodity::class);
    }

    /**
     * @param $commodityId
     * @param $warehouseId
     * @param $count
     * 生成下架方案
     * note: 请确保在事务中调用此函数
     */
    public static function generate($commodityId, $warehouseId, $count, $sourceId, $source, $inContainerIds = [])
    {
        $containers = self::getContainers($commodityId, $warehouseId, $source, $inContainerIds);

        Helper::writeLog('backlog', "generateBacklog: commodityId: " . $commodityId
            . " warehouseId: " . $warehouseId
            . " count: " . $count . " sourceId: " . $sourceId . " source: " . $source);
        Helper::writeLog('backlog', $containers);
        if ($containers->isEmpty()) {
            $query = self::isBulkTask($source) ? BulkWarehouseStorage::query() : WarehousesStorage::query();
            $allContainers = $query->where([
                'commodity_id' => $commodityId,
                'warehouse_id' => $warehouseId,
            ])->get();
            Helper::writeLog('backlog', "commodity: $commodityId, warehouse: $warehouseId 没有可用储位");
            Helper::writeLog('backlog', $allContainers);
            throw new InventoryException('库存不足');
        }
        $totalDeduceCount = 0;
        $totalNeedCount = $count;
        foreach ($containers as $container) {
            $batches = $container->storageCommodity()
                ->where('mounted_count', '>', 0)
                ->where('put_on_at', '>=', $container->take_batch_time)
                ->orderBy('put_on_at', 'asc')
                ->get();
//            dd($batches, $container->storageCommodity()->toSql(), $container->storageCommodity()->getBindings(), BulkStorageBoxItem::all()->toArray());
//            dd($container->toArray(), BulkStorageBoxItem::all()->toArray());
            // 跨区域转移时，需要后进先出，这里按照上架时间倒序排列
            if ($source == WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER) {
                $batches = $batches->sortByDesc('put_on_at');
            }
            Helper::writeLog('backlog', $batches);
            foreach ($batches as $batch) {
                Helper::writeLog('backlog', "current batch: ");
                Helper::writeLog('backlog', $batch);
                // 这个批次可能已有部分用于其他下架方案了，所以可用库存 需要减去该批次 在其他下架方案中已用的数量(草稿中的)
                $batchAvailable = $batch->mounted_count - $batch->backlogsDraft()->sum('count');
                Helper::writeLog('backlog', "batchAvailable: " . $batchAvailable);
                if ($batchAvailable <= 0) {
                    continue;
                }
                $batchDeduceCount = min($batchAvailable, $count);
                $totalDeduceCount += $batchDeduceCount;
                $backlog = new WarehousesStorageCommoditiesBacklog([
                    'status' => WarehousesStorageCommoditiesBacklog::STATUS_DRAFT,
                    'source' => $source,
                    'source_id' => $sourceId,
                    'warehouses_storages_id' => $container->id,
                    'container_id' => $container->container_id,
                    'commodity_id' => $commodityId,
                    'warehouse_id' => $warehouseId,
                    'batch_id' => $batch->id,
                    'count' => $batchDeduceCount,
                    'is_location_last_storage' => false, // not used
                    'serial_number' => 1, // not used
                    'put_on_at' => $batch->put_on_at,
                    'storage_area' => $container->storage_area,
                ]);
                $backlog->save();
                Helper::writeLog('backlog', $backlog);
                // 该批次拿空了，看储位有无下一个批次，如果有，则设置为下一个批次
                // 如果无，则设置为 null;
                if ($batchDeduceCount == $batchAvailable) {
                    $nextBatch = self::getNextBatch($container, $batch);
                    if ($nextBatch) {
                        Helper::writeLog('backlog', "set container {$container->id}, {$container->container_id}, latest batch as: $nextBatch->put_on_at, $nextBatch->id");
                        $container->take_batch_time = $nextBatch->put_on_at;
                        $container->take_batch_id = $nextBatch->id;
                        $container->save();
                    } else {
                        Helper::writeLog('backlog', "set container {$container->id}, {$container->container_id}, latest batch as: null, null");
                        $container->take_batch_time = null;
                        $container->take_batch_id = null;
                        $container->save();
                    }
                }

                $count -= $backlog->count;
                if ($count <= 0) {
                    break 2;
                }
            }
        }
        // 如果把所有批次都拿完了，都无法足够下架，则抛出异常
        // 但补货例外，应当有多少补多少
        if (
            $totalDeduceCount < $totalNeedCount && !in_array($source, WarehouseStorageTask::transferSource())
        ) {
            $commodity = self::isBulkTask($source) ? Commodity::find($commodityId) : BulkCommodity::find($commodityId);
            $barcode = $commodity ? $commodity->barCode : $commodityId;
            throw new InventoryException("商品：{$barcode} 可用库存不足（{$totalDeduceCount}）");
        }
    }

    public function finish()
    {
        // 来源批次库存扣减
        $batch = $this->batch;
        $batch->mounted_count -= $this->count;
        $batch->save();
        $batch->tryRelease();
        $batch->container->tryRelease($this->source);
        if (in_array($this->source, WarehouseStorageTask::transferSource())) {
            $this->finishTransfer($batch);
        }
    }

    public function cancel()
    {
        Helper::writeLog('backlog', 'cancel a backlog:' . json_encode($this->getAttributes()));
        $container = $this->container;
        if ($container->take_batch_time == null || $container->take_batch_time > $this->put_on_at) {
            Helper::writeLog(
                'backlog',
                "set container {$container->id}, {$container->container_id},
                latest batch as: $this->put_on_at, $this->batch_id"
            );
            $container->take_batch_time = $this->put_on_at;
            $container->take_batch_id = $this->batch_id;
            $container->save();
        }

        // 当取消了方案，那么应当要检查下，是否有某些订单可以变为有货了
        BusinessEventsInventory::availableIncreaseEvent(
            $this->commodity->user_id,
            $this->warehouse_id,
            $this->commodity_id,
            self::isBulkTask($this->source) ? BulkOutboundOrder::class : OutboundOrder::class,
            10
        );
    }

    public static function cancelByCondition($condition)
    {
        \DB::transaction(function () use ($condition) {
            Helper::writeLog('backlog', 'cancel by condition' . json_encode($condition));
            $condition['status'] = self::STATUS_DRAFT;
            $backlogs = self::where($condition)->get();
            Helper::writeLog('backlog', $backlogs);
            foreach ($backlogs as $log) {
                $log->runEvent('cancel');
            }
        });
    }

    public static function boot()
    {
        parent::boot();

        self::saved(function (self $model) {
            $model->container->updateLockCount();
        });
    }

    /**
     * @param mixed $batch
     * @return void
     * @throws LogicException
     * 如果是补货，则需要把库存转移至流通区
     */
    public function finishTransfer(mixed $batch): void
    {
        $container = WarehousesStorage::where([
            'commodity_id' => $this->commodity_id,
            'warehouse_id' => $this->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
        ])->first();
        if ($container->maxcount < $container->total_mounted_count + $this->count) {
            Helper::writeLog('backlog', "储位容量不足：{$container->id}，{$container->total_mounted_count}，{$this->count}, {$container->maxcount}");
            throw new LogicException("储位：{$container->container_id} 当前容量已超最大容量");
        }
        // 补货并没有占据新的储位，所以不需要创建储位占据历史
        // 批次信息继承之前批次，以及拿取箱子
        $storageBox = $container->createOrFindStorageBox(false);
        $toBatch = new WarehousesStorageCommodity([
            'container_id' => $container->container_id,
            'put_on_at' => $batch->put_on_at,
            'count' => $this->count,
            'mounted_count' => $this->count,
            'warehouse_id' => $batch->warehouse_id,
            'commodity_id' => $batch->commodity_id,
            'source' => $batch->source,
            'user_id' => $batch->user_id,
            'currency' => $batch->currency,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $storageBox->id,
            'storage_batch_id' => $batch->storage_batch_id,
        ]);
        $toBatch->setAvaiInventoryIncreaseJobDelay(3);
        $toBatch->save();

        // 需要更新储位的 take_batch_time 和 take_batch_id
        if ($container->take_batch_time == null || $container->take_batch_time > $toBatch->put_on_at) {
            Helper::writeLog(
                'backlog',
                "set container {$container->id}, {$container->container_id},
                latest batch as: $toBatch->put_on_at, $toBatch->id"
            );
            $container->take_batch_time = $toBatch->put_on_at;
            $container->take_batch_id = $toBatch->id;
            $container->save();
        }

        $transferLog = new WarehouseStorageTransferLogs([
            'from_warehouses_storages_id' => $this->warehouses_storages_id,
            'to_warehouses_storages_id' => $container->id,
            'from_container_id' => $this->container_id,
            'to_container_id' => $container->container_id,
            'from_storage_area' => Warehouse::AREA_STACK,
            'to_storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => $this->warehouse_id,
            'commodity_id' => $this->commodity_id,
            'count' => $this->count,
            'batch_id' => $batch->id,
            'user_id' => $batch->user_id,
            'source' => $batch->source,
            'source_id' => $this->source_id,
        ]);
        $transferLog->save();
    }


    /**
     * 如果是转移，需要算出流通区的储位
     */
    public function getTransferContainerIdAttribute()
    {
        $result = null;
        if (in_array($this->source, WarehouseStorageTask::transferSource())) {
            $containerRack = WarehousesStorage::where([
                'commodity_id' => $this->commodity_id,
                'warehouse_id' => $this->warehouse_id,
                'storage_area' => Warehouse::AREA_RACK,
            ])->first();

            // 如果 backlog 还是草稿状态，但流通区储位找不到了，那么不符合预期，推送通知
            if (!$containerRack && $this->status == self::STATUS_DRAFT) {
                Feishu::sendNotifyText("补货草稿状态，但流通区储位找不到了，backlog id: {$this->id}", Feishu::LEVEL_ERROR, [
                    Feishu::TAG_STORAGE
                ]);
            }
            $result = $containerRack ? $containerRack->container_id : null;
        }
        return $result;
    }


    /**
     * @whj-notice 当大宗小包还未真正合并时，一些场景需要依赖此函数来区分
     * 等日后合并，很多场景的调用就可以去掉了
     */
    public static function isBulkTask($source)
    {
        return in_array($source, [
            self::SOURCE_BULK_NON_TRANSPORT_ORDER,
            self::SOURCE_BULK_COMMODITY_DISCARD,
            WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
            WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER,
            WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER,
            WarehouseStorageTask::SOURCE_BULK_OUTBOUND_RACK_COMMODITIES_TRANSFER,
            WarehouseStorageTask::SOURCE_BULK_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
            WarehouseStorageTask::SOURCE_BULK_RACK_COMMODITIES_TRANSFER,
            WarehouseStorageTask::SOURCE_BULK_ROBOT_RACK_COMMODITIES_TRANSFER,
            WarehouseStorageTask::SOURCE_BULK_SCATTERED_PUT_AWAY,
            WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE
        ]);
    }


    /**
     * 一些下架任务，需要优先从 密集区下架的
     * 现有：大宗 和 小包 的： 弃置、零星下架、小转大、大转小
     */
    public static function fromStackAreaFirst($source)
    {
        return in_array($source, [
            WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
            WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
            WarehousesStorageCommoditiesBacklog::SOURCE_COMMODITY_DISCARD,

            WarehouseStorageTask::SOURCE_BULK_SCATTERED_PUT_AWAY,
            WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
            WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
            WarehousesStorageCommoditiesBacklog::SOURCE_BULK_COMMODITY_DISCARD,
        ]);
    }
}
