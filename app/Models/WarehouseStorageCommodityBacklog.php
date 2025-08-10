<?php

namespace App\Models;

use App\Commodity;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\BusinessEvents\BusinessEventsInventory;
use App\Services\Internal\Notify\Feishu;
use App\InboundOrder;
use App\InventoryLog;
use App\PutawayWarehouseStorageBatch;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\WarehouseStorageCommodityBacklog
 *
 * @property WarehouseStorageBoxCommodity $batch
 * @property WarehouseStorage $container
 * @property Commodity $commodity
 * @property int $id
 * @property string $status
 * @property string $source
 * @property int $source_id
 * @property int $container_id
 * @property int $commodity_id
 * @property int $warehouse_id
 * @property int $batch_id
 * @property int $warehouses_storages_id 储位ID
 * @property int $count
 * @property string $storage_area 存储区域
 * @property bool $is_location_last_storage
 * @property \Illuminate\Support\Carbon $put_on_at
 * @property int $serial_number
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $transfer_container_id
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 */
class WarehouseStorageCommodityBacklog extends Model implements Auditable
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

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 商品SKU, 请求批次uuid,操作人名称，操作人角色名
        return [
            /** @phpstan-ignore-next-line */
            $this->commodity?->SKU . '-' . $this->commodity?->user_id,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public static function sourceToName($source)
    {
        $name = "";
        switch ($source) {
            case WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.bulk-to-small');
                break;
            case WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.small-to-bulk');
                break;
            case WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.cross-area-transfer');
                break;
            case WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.same-area-transfer');
                break;
            case WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.order-replenishment');
                break;
            case WarehouseStorageTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.robot-order-replenishment');
                break;
            case WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.circulation-area-replenishment');
                break;
            case WarehouseStorageTask::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.robot-circulation-area-replenishment');
                break;
            case WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.return-to-small');
                break;
            case WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.scattered-put-away');
                break;
            case WarehouseStorageCommodityBacklog::SOURCE_ORDER:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.order-outbound');
                break;
            case WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.small-discard');
                break;
            case WarehouseStorageCommodityBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.bulk-non-transport-order');
                break;
            case WarehouseStorageCommodityBacklog::SOURCE_BULK_COMMODITY_DISCARD:
                $name = Helper::trans('warehouse-storage-commodity-backlog.source-to-name.bulk-discard');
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
    public static function getContainers($commodityId, $warehouseId, $source, $inContainerIds = [], $area = null)
    {
        $query = WarehouseStorage::query();
        $query = $query->where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->when(!empty($inContainerIds), function ($query) use ($inContainerIds) {
                $query->whereIn('id', $inContainerIds);
            });

        // 对于指定了下架区域，就从指定的区域下架
        if ($area !== null) {
            $query->where('storage_area', $area);
        } elseif (in_array($source, [self::SOURCE_ORDER, self::SOURCE_BULK_NON_TRANSPORT_ORDER])) {
            // 对于小包订单 和 大宗非转运出库单， 根据商品的出库区域来选择下架储位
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

        if ($containers->isEmpty()) {
            Helper::writeLog('backlog', $query->toSql());
            Helper::writeLog('backlog', $query->getBindings());
        }

        // 针对补货场景，更友好的信息提示：
        if ($containers->isEmpty() && in_array($source, WarehouseStorageTask::transferSource())) {
            $commodity = Commodity::find($commodityId);
            $totalStack = $commodity->totalCountByWarehouse($warehouseId, Warehouse::AREA_STACK);
            $totalBacklog = WarehouseStorageCommodityBacklog::where([
                'commodity_id' => $commodityId,
                'warehouse_id' => $warehouseId,
                'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
                'storage_area' => Warehouse::AREA_STACK
            ])->sum('count');
            $available = $totalStack - $totalBacklog;
            throw new InventoryException(Helper::trans('warehouse-storage-commodity-backlog.get-containers.stack-inventory-insufficient', [
                'barcode' => $commodity->barCode,
                'available' => $available
            ]));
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
     */
    public function container()
    {
        return $this->belongsTo(WarehouseStorage::class, 'warehouses_storages_id');
    }

    /**
     * 下架方案所属的箱子物品表
     */
    public function batch()
    {
        return $this->belongsTo(WarehouseStorageBoxCommodity::class, 'batch_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
    }

    /**
     * 解析预处理零星下架的批次
     * @param $sourceId
     * @param $warehouseId
     * @return array|null
     * @throws LogicException
     */
//    protected static function resolvePreprocessBatches($sourceId, $warehouseId): array|null
//    {
//        $task = WarehouseStorageTask::query()->with('log')->find($sourceId);
//
//        if ($task->log->meta['is_preprocess'] ?? false) {
//            /** @var InboundOrder $inbound */
//            $inbound = InboundOrder::query()
//                ->firstWhere([
//                    'entryId' => $task->log->meta['entry_id'],
//                    'warehouse_id' => $warehouseId,
//                ])
//                ??
//                throw new InventoryException('头程入库单零星下架没有找到对应的头程单');
//            $putawayBatches = PutawayWarehouseStorageBatch::query()
//                ->whereIn('source', [
//                    InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
//                    InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY,
//                ])
//                ->where('source_id', $inbound->id)
//                ->pluck('id')
//                ->all();
//
//            throw_if(
//                count($putawayBatches) <= 0,
//                new InventoryException('头程入库单零星下架对应头程没有找到上架批次')
//            );
//
//            return $putawayBatches;
//        }
//        return null;
//    }

    /**
     * @param $commodityId
     * @param $warehouseId
     * @param $count
     * 生成下架方案
     * note: 请确保在事务中调用此函数
     */
    public static function generate($commodityId, $warehouseId, $count, $sourceId, $source, $inContainerIds = [], $area = null)
    {
        $containers = self::getContainers($commodityId, $warehouseId, $source, $inContainerIds, $area);

        Helper::writeLog('backlog', "generateBacklog: commodityId: " . $commodityId
            . " warehouseId: " . $warehouseId
            . " count: " . $count . " sourceId: " . $sourceId . " source: " . $source . " inContainerIds: " . json_encode($inContainerIds)
            . " area: " . $area);
        Helper::writeLog('backlog', $containers);
        if ($containers->isEmpty()) {
            $query = WarehouseStorage::query();
            $allContainers = $query->where([
                'commodity_id' => $commodityId,
                'warehouse_id' => $warehouseId,
            ])->get();
            Helper::writeLog('backlog', "commodity: $commodityId, warehouse: $warehouseId 没有可用储位");
            Helper::writeLog('backlog', $allContainers);
            throw new InventoryException(Helper::trans('warehouse-storage-commodity-backlog.generate.inventory-insufficient'));
        }
        /**
         * 这里需要做一些判断，现在新增了一个头程预处理零星下架，
         * 如果是头程预处理零星下架，那么下架的批次应该是指定头程的批次，
         */
//        /** @var array|null $putawayBatches */
//        $putawayBatches = $source == WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY
//            ? self::resolvePreprocessBatches($sourceId, $warehouseId)
//            : null;

        $appointBatches = null;
        // 这里要看下，如果走的是，选择批次零星下架，那么此处拿出来需要下架的批次，指定批次来下架
        if ($source == WarehouseStorageTask::SOURCE_APPOINT_BATCH_SCATTERED_PUT_AWAY) {
            $task = WarehouseStorageTask::query()->with('log')->find($sourceId);
            $appointBatches = $task->log->meta['batchIds'] ?? null;
            throw_if(
                $appointBatches === null,
                new InventoryException(
                    Helper::trans('warehouse-storage-commodity-backlog.generate.batch-ids-not-found')
                )
            );
        }

        $totalDeduceCount = 0;
        $totalNeedCount = $count;
        foreach ($containers as $container) {
            $batches = $container->storageCommodity()
                ->where('mounted_count', '>', 0)
                ->where('put_on_at', '>=', $container->take_batch_time)
                // 如果是选择批次零星下架，那么此处拿去下架的批次，指定批次来下架
                ->when($appointBatches, function ($query) use ($appointBatches) {
                    $query->whereIn('id', $appointBatches);
                })
                // 这里加上一个判断，$putawayBatches 变量在 头程预处理零星下架 场景下，会被赋值
//                ->when(!empty($putawayBatches), function ($query) use ($putawayBatches) {
//                    $query->whereIn('storage_batch_id', $putawayBatches);
//                })
                ->orderBy('put_on_at', 'asc')
                ->get();
            // 跨区域转移时，需要后进先出，这里按照上架时间倒序排列
            if (in_array($source, [WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER, WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER])) {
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
                $backlog = new WarehouseStorageCommodityBacklog([
                    'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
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
            $commodity = Commodity::find($commodityId);
            $barcode = $commodity ? $commodity->barCode : $commodityId;
            throw new InventoryException(Helper::trans('warehouse-storage-commodity-backlog.generate.inventory-insufficient-2', [
                'barcode' => $barcode,
                'totalDeduceCount' => $totalDeduceCount
            ]));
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
        /** @var WarehouseStorage|null $container */
        $container = $this->container()->first();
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
            $model->container()->first()->updateLockCount();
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
        $container = WarehouseStorage::where([
            'commodity_id' => $this->commodity_id,
            'warehouse_id' => $this->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
        ])->first();
        if ($container->maxcount < $container->total_mounted_count + $this->count) {
            Helper::writeLog('backlog', "储位容量不足：{$container->id}，{$container->total_mounted_count}，{$this->count}, {$container->maxcount}");
            throw new LogicException(Helper::trans('warehouse-storage-commodity-backlog.finish-transfer.container-capacity-exceeded', ['container_id' => $container->container_id]));
        }
        // 补货并没有占据新的储位，所以不需要创建储位占据历史
        // 批次信息继承之前批次，以及拿取箱子
        $storageBox = $container->createOrFindStorageBox(false);
        $toBatch = new WarehouseStorageBoxCommodity([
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
            $containerRack = WarehouseStorage::where([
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
     * 一些下架任务，需要优先从 密集区下架的
     * 现有：大宗 和 小包 的： 弃置、零星下架、小转大、大转小
     */
    public static function fromStackAreaFirst($source)
    {
        return in_array($source, [
            WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
            WarehouseStorageTask::SOURCE_APPOINT_BATCH_SCATTERED_PUT_AWAY, // 指定批次零星下架
            WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
            WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD,

            WarehouseStorageTask::SOURCE_BULK_SCATTERED_PUT_AWAY,
            WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
            WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
            WarehouseStorageCommodityBacklog::SOURCE_BULK_COMMODITY_DISCARD,
        ]);
    }
}
