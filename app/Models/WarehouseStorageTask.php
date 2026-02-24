<?php

namespace App\Models;

use App\BackendTask;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\WarehouseStorageTask\FinishBulkCommodityRequest;
use App\Http\Requests\Admin\WarehouseStorageTask\FinishCommodityRequest;
use App\InventoryLog;
use App\MessageHelper;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Services\Business\BackendTask\BTaskAdminBatchOutboundOrderPrintLabels;
use App\Services\Business\BusinessEvents\BusinessEventsInventory;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Business\Inventory\WarehouseManager;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use App\Warehouse;
use App\WarehouseStocktakeRecommendStorageLog;
use App\WarehouseStorage;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\WarehouseStorageTask
 *
 * @property WarehouseStorageTaskLog $log
 * @property Commodity $commodity
 * @property int $user_id
 * @property int $id
 * @property string $status
 * @property string $source_type
 * @property int $source_id
 * @property int $commodity_id
 * @property int $warehouse_id
 * @property int $count
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read Commodity|null $bulkCommodity
 * @property-read mixed $actions
 * @property-read mixed $area_can_stack
 * @property-read mixed $area_must_rack
 * @property-read bool $can_cancel
 * @property-read mixed $from_container
 * @property-read mixed $order_area
 * @property-read mixed $target_barcode
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 */
class WarehouseStorageTask extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use StateMachine;
    use SoftDeletes;

    protected $guarded = [];

    public const STATUS_DRAFT = 'draft'; //小转大，默认先不生成下架方案，所以置为草稿，由管理员点击后生成方案
    public const STATUS_STARTING = 'starting';

    public const STATUS_FINISHED = 'finished';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_REJECTED = 'rejected';

    public const STATUS_PICKING = 'picking';   // 机器人补货一阶段，密集区拿货
    public const STATUS_STOCKING = 'stocking'; // 机器人补货二阶段，清点
    public const STATUS_ON_SHELF = 'on_shelf'; // 机器人补货三阶段，上架

    public const SOURCE_SCATTERED_PUT_AWAY = 'scattered_put_away'; // 零星下架
    public const SOURCE_APPOINT_BATCH_SCATTERED_PUT_AWAY = 'appoint_batch_scattered_put_away'; // 零星下架
    public const SOURCE_BULK_SCATTERED_PUT_AWAY = 'bulk_scattered_put_away'; // 大宗零星下架
    public const SOURCE_COMMODITIES_CHANGE_TYPE = 'commodities_change_type'; //小转大
    public const SOURCE_BULK_COMMODITY_CHANGE_TYPE = 'bulk_commodity_change_type'; //大转小
    public const SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE = 'return_plan_commodity_change_type';  // 退仓商品转为一般货物
    public const SOURCE_COMMODITY_TRANSFER = 'commodity_transfer'; //商品同区域转移
    public const SOURCE_BULK_COMMODITY_TRANSFER = 'bulk_commodity_transfer'; // 大宗商品同区域转移
    public const SOURCE_COMMODITY_CROSS_AREA_TRANSFER = 'commodity_cross_area_transfer'; //商品跨区域转移
    public const SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER = 'bulk_commodity_cross_area_transfer'; //大宗商品跨区域转移
    public const SOURCE_RACK_COMMODITIES_TRANSFER = 'rack_commodities_transfer'; // 手动补货
    public const SOURCE_BULK_RACK_COMMODITIES_TRANSFER = 'bulk_rack_commodities_transfer'; // 大宗手动补货
    public const SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER = 'outbound_rack_commodities_transfer'; // 出库单补货
    public const SOURCE_BULK_OUTBOUND_RACK_COMMODITIES_TRANSFER = 'bulk_outbound_rack_commodities_transfer'; // 大宗出库单补货

    public const SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER = 'robot_outbound_rack_commodities_transfer'; // 出库单机器人补货
    public const SOURCE_BULK_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER = 'bulk_robot_outbound_rack_commodities_transfer'; // 大宗出库单机器人补货
    public const SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER = 'robot_rack_commodities_transfer'; // 机器人补货
    public const SOURCE_BULK_ROBOT_RACK_COMMODITIES_TRANSFER = 'bulk_robot_rack_commodities_transfer'; // 大宗机器人补货

    // 大转小转移方案
    public $shelvesData = '';

    // 大转小传参
    public FinishBulkCommodityRequest $bulkCommodityShelvesRequest;
    // 小转大传参
    public FinishCommodityRequest $commodityShelvesRequest;

    protected $appends = [
        'order_area', // 带出商品的发货区域,有些场景下需要
        'area_must_rack', //发货区域是否必须改为流通区
        'area_can_stack', //发货区域能否改为密集区
        'can_cancel', // 是否能取消
        'actions',
    ];

    /**
     * 需要走补货的来源
     */
    public static function transferSource()
    {
        return [
            self::SOURCE_RACK_COMMODITIES_TRANSFER,
            self::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER,
            self::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER,
            self::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,

            // 以下为大宗的
            self::SOURCE_BULK_RACK_COMMODITIES_TRANSFER,
            self::SOURCE_BULK_OUTBOUND_RACK_COMMODITIES_TRANSFER,
            self::SOURCE_BULK_ROBOT_RACK_COMMODITIES_TRANSFER,
            self::SOURCE_BULK_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
        ];
    }

    /**
     * 需要走小包上架的来源
     */
    public static function putAwayCommoditySource()
    {
        return [
            self::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
            self::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
        ];
    }

    /**
     * 需要走大宗上架的来源
     * @return string[]
     */
    public static function putAwayBulkCommoditySource()
    {
        return [
            self::SOURCE_COMMODITIES_CHANGE_TYPE
        ];
    }

    /**
     * @deprecated
     * 所有任务状态(包括机器人)
     */
    public static function allTaskStatus()
    {
        Helper::deprecatedLog("allTaskStatus");
        return [
            static::STATUS_DRAFT,
            static::STATUS_STARTING,
            static::STATUS_PICKING,  // 机器人补货一阶段，密集区拿货
            static::STATUS_STOCKING, // 机器人补货二阶段，清点
            static::STATUS_ON_SHELF, // 机器人补货三阶段，上架
            static::STATUS_FINISHED,
            static::STATUS_CANCELED,
            static::STATUS_REJECTED,
        ];
    }

    /**
     * @deprecated
     * 未结束的状态
     */
    public static function completedStatus()
    {
        Helper::deprecatedLog("completedStatus");
        return [
            static::STATUS_FINISHED,
            static::STATUS_CANCELED,
            static::STATUS_REJECTED,
        ];
    }

    public function stateColumn()
    {
        return 'status';
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $states = [
            static::STATUS_DRAFT,
            static::STATUS_STARTING,
            static::STATUS_FINISHED,
            static::STATUS_CANCELED,
            static::STATUS_REJECTED,
        ];
        $events = [
            [
                'name' => 'start',
                'from' => [
                    static::STATUS_DRAFT,
                    static::STATUS_STARTING
                ],
                'to' => static::STATUS_STARTING,
                'before' => function () {
                    SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
                    $lock = Commodity::banByConcurrency($this->commodity_id, $this->warehouse_id, 'startTask');
                    // 生成下架方案，
                    try {
                        $this->startGenerateBackLog();
                    } finally {
                        // 生成下架方案是有可能抛出异常的， 此处的锁需要在异常抛出后同样释放
                        Commodity::releaseLock($lock, $this->commodity_id, 'startTask');
                    }

                    // 生成推荐储位方案
                    $this->startGenerateShelvesData();
                },
                'after' => function () {
                },
            ],
            [
                'name' => 'finish',
                'from' => [static::STATUS_DRAFT, static::STATUS_STARTING],
                'to' => static::STATUS_FINISHED,
                'before' => function () {
                    SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
                    $this->finish();
                },
                'after' => function () {
                },
            ],
            [
                'name' => 'cancel',
                'from' => [static::STATUS_STARTING, static::STATUS_DRAFT],
                'to' => static::STATUS_CANCELED,
                'before' => function () {
                    SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
                    $this->cancel();
                },
                'after' => function () {
                },
            ],
            [
                'name' => 'reject',
                'from' => static::STATUS_DRAFT,
                'to' => static::STATUS_REJECTED,
                'before' => function () {
                    SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
                    $this->reject();
                },
                'after' => function () {
                },
            ],
        ];

        $defaultState = static::STATUS_DRAFT;
        $this->createMachine($states, $defaultState, $events);
    }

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

    public function getActionsAttribute()
    {
        // cancel 取消
        // transfer-same-area 同区转移
        // transfer-cross-area 跨区转移
        // scattered-put-away 零星下架
        // manual-restock 手动补货
        // outbound-restock 出库补货

        return $this->getAdminActions();
    }

    public function getAdminActions()
    {

        $actions = [];

        if ($this->can_cancel) {
            $actions = array_merge($actions, ['cancel']);
        }

        if ($this->status == static::STATUS_DRAFT || $this->status == static::STATUS_STARTING) {
            switch ($this->source_type) {
                case static::SOURCE_COMMODITY_TRANSFER:
                    $actions = array_merge($actions, ['transfer-same-area']);
                    break;
                case static::SOURCE_COMMODITY_CROSS_AREA_TRANSFER:
                    $actions = array_merge($actions, ['transfer-cross-area']);
                    break;
                case static::SOURCE_SCATTERED_PUT_AWAY:
                    $actions = array_merge($actions, ['scattered-put-away']);
                    break;
                case static::SOURCE_RACK_COMMODITIES_TRANSFER:
                    $actions = array_merge($actions, ['manual-restock']);
                    break;
                case static::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER:
                    $actions = array_merge($actions, ['outbound-restock']);
                    break;
                default:
                    break;
            }
        }
        return $actions;
    }

    /**
     * 获取大转小转移方案
     */
    public function getShelvesData()
    {
        return $this->shelvesData;
    }

    /**
     * 大宗小包合并后source_type 统一返回
     * 不管是传原大宗或小包的source_type，都返回二者的source_type
     * @param $sourceType
     * @return array
     */
    public static function getCombineAfterSourceType($sourceType): array
    {
        $combineAfterSourceType = [
            [self::SOURCE_BULK_COMMODITY_CHANGE_TYPE, self::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE], //大转小，退仓商品转为一般货物。是只属于同一种业务
            [self::SOURCE_SCATTERED_PUT_AWAY, self::SOURCE_BULK_SCATTERED_PUT_AWAY],     //零星下架
            [self::SOURCE_COMMODITY_TRANSFER, self::SOURCE_BULK_COMMODITY_TRANSFER],  //同区域转移
            [self::SOURCE_COMMODITY_CROSS_AREA_TRANSFER, self::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER], //跨区域转移
            [self::SOURCE_RACK_COMMODITIES_TRANSFER, self::SOURCE_BULK_RACK_COMMODITIES_TRANSFER],//手动补货
            [self::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER, self::SOURCE_BULK_OUTBOUND_RACK_COMMODITIES_TRANSFER],//出库单补货
            [self::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER, self::SOURCE_BULK_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER],//出库单机器人补货
            [self::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER, self::SOURCE_BULK_ROBOT_RACK_COMMODITIES_TRANSFER],//机器人补货
        ];
        foreach ($combineAfterSourceType as $lists) {
            if (in_array($sourceType, $lists) !== false) {
                return $lists;
            }
        }
        return [];
    }

    /**
     * 设置大转小转移方案
     * @param $shelvesData
     * @return void
     */
    public function setShelvesData($shelvesData)
    {
        $this->shelvesData = $shelvesData;
    }

    public function log()
    {
        return $this->hasOne(WarehouseStorageTaskLog::class, 'task_id', 'id');
    }

    public function backLogs()
    {
        return WarehouseStorageCommodityBacklog::where('source_id', $this->id)->with(['container'])->get();
    }

    /**
     * 生成的下架方案中，是以批次为单位的
     * 但一些场景下，是给管理员看的，并不需要知道批次的信息，只需要知道从多少储位拿多少个就可以
     * 所以对 backlogs 按照储位来累加数量
     */
    public function backLogsGroupByContainer()
    {
        $result = [];
        $backLogs = $this->backLogs();
        foreach ($backLogs as $backLog) {
            $container = $backLog->container()->first();
            $backLog->container_id = $container->join_container_id ?? null;
            if (!isset($result[$backLog->warehouses_storages_id])) {
                $result[$backLog->warehouses_storages_id] = $backLog;
            } else {
                $result[$backLog->warehouses_storages_id]->count += $backLog->count;
            }
        }
        return array_values($result);
    }

    public function finish()
    {
        $lock = Commodity::banByConcurrency($this->commodity_id, $this->warehouse_id, 'finishTask');

        if ($this->source_type == self::SOURCE_SCATTERED_PUT_AWAY) {
            // 零星下架
            $manager = new WarehouseManager();
            $manager->outbound(
                $this->commodity_id,
                $this->warehouse_id,
                $this->count,
                InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
                $this->id,
                self::SOURCE_SCATTERED_PUT_AWAY,
            );
        } elseif ($this->source_type == self::SOURCE_BULK_SCATTERED_PUT_AWAY) {
            // 大宗零星下架
            $manager = new WarehouseManager();
            $manager->outbound(
                $this->commodity_id,
                $this->warehouse_id,
                $this->count,
                InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
                $this->id,
                self::SOURCE_BULK_SCATTERED_PUT_AWAY,
            );
        } else {
            \DB::transaction(function () {
                $backlogs = $this->backLogs();
                foreach ($backlogs as $backlog) {
                    $backlog->runEvent('finish');
                }
            });
        }
        Commodity::releaseLock($lock, $this->commodity_id, 'finishTask');
    }


    /**
     * @param $targetContainer
     * @param $orderArea
     * @param $backlogs 出库单下架方案数据，传入此参数会同步转移下架方案
     * @return void
     * @throws LogicException
     * @throws \App\Exceptions\InventoryException
     */
    public function finishCommodityTransfer($targetContainer, $orderArea, $backlogs = null)
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
        if (!in_array($this->status, [self::STATUS_DRAFT, self::STATUS_STARTING])) {
            throw new LogicException(Helper::trans("warehouse-storage-task.finish-commodity-transfer.invalid-status", [
                'status' => $this->status
            ]));
        }
        if ($targetContainer->commodity_id != null && $targetContainer->commodity_id != $this->commodity_id) {
            throw new LogicException(Helper::trans("warehouse-storage-task.finish-commodity-transfer.target-occupied", [
                'container_id' => $targetContainer->container_id
            ]));
        }
        $storageClass = WarehouseStorage::class;
        $commodityClass = Commodity::class;
        /** @var WarehouseStorage $fromContainer */
        $fromContainer = $storageClass::query()
            ->find($this->log->meta['from_container_id']);
        if ($fromContainer->storage_area == Warehouse::AREA_STACK && $targetContainer->storage_area == Warehouse::AREA_RACK) {
            //从密集区到流通区跨区转移时。要限制下如果部份库存转入的流通区和原流通区储位不一致就不能转移
            $commodityRack = WarehouseStorage::query()->where([
                'commodity_id' => $this->commodity_id,
                'storage_area' => Warehouse::AREA_RACK,
                'warehouse_id' => $this->warehouse_id,
            ])->first();
            //且目标储位和原来的流通区储位不是同一个流通区储位
            if ($commodityRack && $commodityRack->id != $targetContainer->id) {
                throw new LogicException(Helper::trans("warehouse-storage-task.finish-commodity-transfer.existing-rack", [
                    'existing_container_id' => $commodityRack->container_id,
                    'new_container_id' => $targetContainer->container_id
                ]));
            }
        }
        \DB::transaction(function () use ($orderArea, $targetContainer, $fromContainer, $storageClass, $commodityClass, $backlogs) {
            // 先切换数据类型
            $targetContainer->save();
            // 如果 target 是新的储位，其 maxcount 为 0，需要修改为 from 的 maxcount
            if ($targetContainer->maxcount == 0) {
                $targetContainer->maxcount = $fromContainer->maxcount;
                $targetContainer->save();
            }
            // 由于每次转移并不是一定继承来源储位maxcount，那么在此处判断是否超过了目标储位的最大容量
            if ($targetContainer->maxcount < ($targetContainer->getTotalMountedCountAttribute() + $this->count)) {
                throw new LogicException(Helper::trans("warehouse-storage-task.finish-commodity-transfer.over-capacity", [
                    'container_id' => $targetContainer->container_id
                ]));
            }

            $commodity = $this->commodity;
            // 判断一下是否是占据新的储位
            $isNewStorage = false;
            if (is_null($targetContainer->commodity)) {
                // 创建储位占据历史
                $targetContainer->histories()->create([
                    'user_id' => $commodity->user_id,
                    'type' => $storageClass::TYPE_BOX,
                    'source' => InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY,//@todo 待确认是否使用此来源
                    'held_at' => Carbon::now(),
                    // 最后扣费时间 null
                    'last_paid_at' => null,
                    'next_paid_at' => Carbon::now(),
                ]);
                $isNewStorage = true;
            }
            // 老的箱子不用管， 看情况是否创建新的箱子
            $targetContainer->commodity_id = $this->commodity_id;
            $storageBox = $targetContainer->createOrFindStorageBox($isNewStorage);
            $batchMapIds = [];

            if (in_array($this->source_type, [self::SOURCE_COMMODITY_TRANSFER, self::SOURCE_BULK_COMMODITY_TRANSFER])) {
                // 同区域转移，把原储位的所有批次，储位号都改为目标储位的储位号
                $batches = $fromContainer->storageCommodity()
                    ->where('mounted_count', '>', 0)
                    ->whereNull('released_at')->get();
                foreach ($batches as $batch) {
                    $batch->container_id = $targetContainer->container_id;
                    // 批次转换到新储位，那么要用新储位的箱子。
                    $batch->box_id = $storageBox->id;
                    $batch->save();
                    $this->createTransferLog($fromContainer, $targetContainer, $batch, $batch->mounted_count);
                    $batchMapIds[$batch->id] = $batch->id;
                }
                if ($targetContainer->take_batch_time == null || ($fromContainer->take_batch_time != null && ($targetContainer->take_batch_time > $fromContainer->take_batch_time))) {
                    // 如果目标储位的取货时间为空，或者比原储位的取货时间晚，那么就修改；
                    $targetContainer->take_batch_id = $fromContainer->take_batch_id;
                    $targetContainer->take_batch_time = $fromContainer->take_batch_time;
                }
            } else {
                // 跨区域转移，先找到下架方案
                $backLogs = WarehouseStorageCommodityBacklog::where([
                    'commodity_id' => $this->commodity_id,
                    'warehouse_id' => $this->warehouse_id,
                    'source_id' => $this->id,
                    'source' => $this->source_type,
                    'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
                ])->get();
                foreach ($backLogs as $backLog) {
                    // 修改下架方案状态
                    $backLog->status = WarehouseStorageCommodityBacklog::STATUS_CONFIRM;
                    $backLog->save();
                    // 批次扣减库存，及释放储位，同时创建一个在目标储位的新批次
                    $batch = $backLog->batch;
                    Helper::writeLog('backlog', 'current batch: ');
                    Helper::writeLog('backlog', $batch);
                    $batch->mounted_count -= $backLog->count;
                    $batch->save();
                    $batch->tryRelease();

                    $targetBatch = $batch->replicate();
                    $targetBatch->count = $backLog->count;
                    $targetBatch->mounted_count = $backLog->count;
                    $targetBatch->container_id = $targetContainer->container_id;
                    $targetBatch->storage_area = $targetContainer->storage_area;
                    $targetBatch->released_at = null;
                    // 批次转换到新储位，那么要用新储位的箱子。
                    $targetBatch->box_id = $storageBox->id;
                    $targetBatch->save();

                    $this->createTransferLog($fromContainer, $targetContainer, $batch, $backLog->count);
                    if ($targetContainer->take_batch_id == null || $targetContainer->take_batch_time > $targetBatch->put_on_at) {
                        $targetContainer->take_batch_id = $targetBatch->id;
                        $targetContainer->take_batch_time = $targetBatch->put_on_at;
                    }
                    $batchMapIds[$batch->id] = $targetBatch->id;
                }

                // 变更发货区域
                //密集区转移到流通区，必须修改发货区域为流通区
                if (
                    $targetContainer->storage_area == Warehouse::AREA_RACK && $orderArea != Warehouse::AREA_RACK &&
                    $fromContainer->storage_area == Warehouse::AREA_STACK
                ) {
                    throw new LogicException(Helper::trans("warehouse-storage-task.finish-commodity-transfer.must-rack"));
                }
                //流通区转移到密集区，需要流通区库存为0后，才能修改发货区域为密集区
                if (
                    $targetContainer->storage_area == Warehouse::AREA_STACK && $orderArea == Warehouse::AREA_STACK &&
                    $fromContainer->getTotalMountedCountAttribute() > 0 && $fromContainer->storage_area == Warehouse::AREA_RACK
                ) {
                    throw new LogicException(Helper::trans("warehouse-storage-task.finish-commodity-transfer.need-empty"));
                }
                $commodityClass::updateOutboundAreaStatic($this->commodity_id, $this->warehouse_id, $orderArea);
            }
            $targetContainer->user_id = $commodity->user_id;
            $targetContainer->commodity_id = $this->commodity_id;
            $targetContainer->save();
            $this->status = self::STATUS_FINISHED;
            $this->save();
            //正常来说，就按照转移的规则释放，也就是释放掉储位
            $releaseFrom = self::SOURCE_COMMODITY_TRANSFER;
            if (
                in_array($this->source_type, [self::SOURCE_COMMODITY_CROSS_AREA_TRANSFER, self::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER]) &&
                $targetContainer->storage_area == Warehouse::AREA_STACK && $orderArea == Warehouse::AREA_RACK
            ) {
                // 但是如果是跨区域转移，且为流转密，但是发货区域还为流通区，那么就正常释放
                // 也就是在有密集区的情况下，流通区需要保留
                $releaseFrom = null;
            }
            $fromContainer->tryRelease($releaseFrom);

            //下架方案转移
            if ($backlogs) {
                //下架方案转移，只支持源储位全部库存转出。
                //验证源储位是否已释放
                if (!is_null($fromContainer->commodity_id)) {
                    throw new LogicException(Helper::trans("warehouse-storage-task.finish-commodity-transfer.must-from-container-empty"));
                }
                $backlogsOrders = [];
                if ($isNewStorage) {
                    //占据的新储位，则只需要把下架方案的储位信息改为目标储位
                    foreach ($backlogs as $backlog) {
                        $backlog->warehouses_storages_id = $targetContainer->id;
                        $backlog->container_id = $targetContainer->container_id;
                        $backlog->storage_area = $targetContainer->storage_area;
                        if (!isset($batchMapIds[$backlog->batch_id])) {
                            throw new LogicException(Helper::trans("warehouse-storage-task.finish-commodity-transfer.batch-map-error"));
                        }
                        $backlog->batch_id = $batchMapIds[$backlog->batch_id];//改新批次id
                        $backlog->save();

                        if (isset($backlogsOrders[$backlog->source_id])) {
                            $backlogsOrders[$backlog->source_id]['count'] += $backlog->count;
                        } else {
                            $backlogsOrders[$backlog->source_id] = [
                                'source_id' => $backlog->source_id,
                                'count' => $backlog->count,
                                'source' => $backlog->source,
                            ];
                        }
                    }
                } else {
                    //非占据的新储位，则需要要先把原下架方案取消掉，重新生成新的下架方案。（先进先出规则）
                    foreach ($backlogs as $backlog) {
                        if (
                            $backlog->status == WarehouseStorageCommodityBacklog::STATUS_DRAFT &&
                            $backlog->source == WarehouseStorageCommodityBacklog::SOURCE_ORDER
                        ) {
                            //取消原下架方案
                            $backlog->status = WarehouseStorageCommodityBacklog::STATUS_CANCEL;
                            $backlog->save();
                            /** @var WarehouseStorage|null $container */
                            $container = $backlog->container()->first();
                            //原储位最老批次还原
                            if ($container->take_batch_time == null || $container->take_batch_time > $backlog->put_on_at) {
                                $container->take_batch_time = $backlog->put_on_at;
                                $container->take_batch_id = $backlog->batch_id;
                                $container->save();

                                //转入储位最老批次同步修改
                                if ($targetContainer->take_batch_time == null || $targetContainer->take_batch_time > $container->take_batch_time) {
                                    $targetContainer->take_batch_time = $container->take_batch_time;
                                    $targetContainer->take_batch_id = $container->take_batch_id;
                                    $targetContainer->save();
                                }
                            }

                            if (isset($backlogsOrders[$backlog->source_id])) {
                                $backlogsOrders[$backlog->source_id]['count'] += $backlog->count;
                            } else {
                                $backlogsOrders[$backlog->source_id] = [
                                    'source_id' => $backlog->source_id,
                                    'count' => $backlog->count,
                                    'source' => $backlog->source,
                                ];
                            }
                        }
                    }
                    //原储位已被取消下架方案数据重新到新储位来生成新的下架方案
                    foreach ($backlogsOrders as $backlogOrder) {
                        WarehouseStorageCommodityBacklog::generate(
                            $targetContainer->commodity_id,
                            $targetContainer->warehouse_id,
                            $backlogOrder['count'],
                            $backlogOrder['source_id'],
                            $backlogOrder['source'],
                            [$targetContainer->id] //只从这个储位生成
                        );
                    }
                }

                //二次分拣hybrid_picking_order_job_tasks 数据迁移
                $checkHybridLists = HybridPickingOrderJobTask::query()
                    ->whereIn('state', [
                        HybridPickingOrderJobTask::STATE_CREATED,
                        HybridPickingOrderJobTask::STATE_PROCESSING,
                        HybridPickingOrderJobTask::STATE_FAILED,
                    ])->where([
                        'warehouse_id' => $this->warehouse_id,
                        'commodity_id' => $this->commodity_id,
                        'storage_area' => $fromContainer->storage_area,
                        'container_id' => $fromContainer->container_id,
                    ])->get();
                if ($checkHybridLists->isNotEmpty()) {
                    foreach ($checkHybridLists as $checkHybridList) {
                        $checkHybridList->storage_area = $targetContainer->storage_area;
                        $checkHybridList->container_id = $targetContainer->container_id;
                        $checkHybridList->task_location = $targetContainer->storage_area . '-' . $targetContainer->container_id;
                        $checkHybridList->save();
                        //二次分拣 hybrid_picking_order_job_pickings 数据迁移
                        $picksLists = $checkHybridList->picks;
                        if ($picksLists->isNotEmpty()) {
                            foreach ($picksLists as $picksList) {
                                $picksList->storage_area = $targetContainer->storage_area;
                                $picksList->container_id = $targetContainer->container_id;
                                $picksList->task_location = $targetContainer->storage_area . '-' . $targetContainer->container_id;
                                $picksList->save();
                            }
                        }
                    }
                }

                //机器人robot_order_job_tasks 数据迁移
                $checkRobotLists = RobotOrderJobTask::query()
                    ->whereIn('state', [
                        RobotOrderJobTask::STATE_CREATED,
                        RobotOrderJobTask::STATE_PROCESSING,
                        RobotOrderJobTask::STATE_FAILED,
                    ])->where([
                        'warehouse_id' => $this->warehouse_id,
                        'commodity_id' => $this->commodity_id,
                        'storage_area' => $fromContainer->storage_area,
                        'container_id' => $fromContainer->container_id,
                    ])->get();
                if ($checkRobotLists->isNotEmpty()) {
                    foreach ($checkRobotLists as $checkRobotList) {
                        $checkRobotList->storage_area = $targetContainer->storage_area;
                        $checkRobotList->container_id = $targetContainer->container_id;
                        $checkRobotList->task_location = $targetContainer->storage_area . '-' . $targetContainer->container_id;
                        $checkRobotList->save();
                    }
                }

                //重新打水印
                foreach ($backlogsOrders as $backlogOrder) {
                    $order = OutboundOrder::query()->where("id", $backlogOrder['source_id'])->first();
                    if ($order) {
                        try {
                            $allSufficiency = $order->items->every(function ($item) {
                                return $item->refresh()->lock_status == OrderItem::SKU_SUFFINCIENCY;
                            });

                            $isLabelImageWatermark = false;
                            if (
                                $order->order_type != OutboundOrder::TYPE_TRANSFER && $allSufficiency && in_array($order->state, [ //已分拣之前的状态，需要打水印
                                    OutboundOrder::STATE_WAITING_FOR_SORT,
                                    OutboundOrder::STATE_SORTING,
                                    OutboundOrder::STATE_CONFIRMING,
                                    OutboundOrder::STATE_ACCOUNTING_INVENTORY
                                ])
                            ) {
                                $order->checkRobotPickable();
                                $order->labelImageWatermarkByKafka();
                                $isLabelImageWatermark = true;
                            }
                            //检查当前订单是否有批次正在分拣中
                            if ($isLabelImageWatermark && $order->batch_id) {
                                $batchInfo = OutboundOrderPickingBatch::query()->where('id', $order->batch_id)->first();
                                if ($batchInfo && $batchInfo->state == OutboundOrderPickingBatch::STATE_SORTING) {
                                    //检查批次是否有已完成的打印标签的任务，如果有则删除，让重新生成新的标签
                                    $tasks = BackendTask::query()->where('type', BTaskAdminBatchOutboundOrderPrintLabels::TYPE)
                                        ->where('status', BackendTask::STATUS_ENDED)
                                        ->whereJsonContains('params->ids', (string)$order->batch_id)
                                        ->get();
                                    if ($tasks->isNotEmpty()) {
                                        foreach ($tasks as $task) {
                                            $task->delete();
                                        }
                                    }
                                }
                            }
                        } catch (LogicException $e) {
                            Helper::writeLog('item_lock', $e->getMessage());
                        }
                    }
                }
            }
        });
    }

    public function updateRecommendContainer($containers)
    {
        \DB::transaction(function () use ($containers) {
            WarehouseStocktakeRecommendStorageLog::where('source_id', $this->id)->delete();
            foreach ($containers as $container) {
                $recommend = new WarehouseStocktakeRecommendStorageLog([
                    'source_type' => WarehouseStocktakeRecommendStorageLog::SOURCE_TYPE_TRANSFER,
                    'source_id' => $this->id,
                    'warehouse_id' => $this->warehouse_id,
                    'commodity_id' => $this->commodity_id,
                    'container_id' => $container['container_id'],
                    'storage_area' => $container['storage_area'],
                    'warehouses_storages_id' => $container['id'],
                    'maxcount' => $container['maxcount'] ?? 0,
                    'can_count' => $container['maxcount'] ?? 0,
                    'user_id' => $this->user_id,
                ]);
                $recommend->save();
            }
        });
    }

    /**
     * @param $commodityId
     * @param $warehouseId
     * @param $recommendContainers
     * @param $fromContainer
     * @param $sourceType
     * @param $count
     * @param $isCheckBackLogWhenTransfer 是否跳过下架方案的检测（在库存转移时，跳过下架方案检测）
     * @return WarehouseStorageTask|null
     * @throws \Throwable
     */
    public static function commodityTransferGenerate($commodityId, $warehouseId, $recommendContainers, $fromContainer, $sourceType, $count, $isCheckBackLogWhenTransfer = false)
    {
        $user = auth('admin')->user() ?
            auth('admin')->user() : Auth::guard('web')->user();
        $task = null;

        \DB::transaction(function () use ($count, $sourceType, $fromContainer, $recommendContainers, $user, $warehouseId, $commodityId, &$task, $isCheckBackLogWhenTransfer) {
            if (!$isCheckBackLogWhenTransfer) {
                self::notBacklogWhenTransfer($commodityId, $warehouseId, $sourceType);
            }

            // 大宗/小包商品转移取储位的全部数量
            $transferCount = in_array($sourceType, [self::SOURCE_COMMODITY_TRANSFER, self::SOURCE_BULK_COMMODITY_TRANSFER]) ? $fromContainer->total_mounted_count : $count;
            $task = new WarehouseStorageTask([
                'source_type' => $sourceType,
                'source_id' => $commodityId,
                'commodity_id' => $commodityId,
                'warehouse_id' => $warehouseId,
                'user_id' => $user->id,
                'count' => $transferCount,
            ]);
            $task->save();
            $task->log()->create([
                'meta' => [
                    'from_container_id' => $fromContainer->id,
                    'from_storage_area' => $fromContainer->storage_area,
                    'from_container_container_id' => $fromContainer->container_id,
                ],
            ]);
            // 如果是跨区域转移(大宗/小包)，需要生成下架方案
            if (
                $sourceType == self::SOURCE_COMMODITY_CROSS_AREA_TRANSFER ||
                $sourceType == self::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER
            ) {
                WarehouseStorageCommodityBacklog::generate(
                    $commodityId,
                    $warehouseId,
                    $transferCount,
                    $task->id,
                    $sourceType,
                    [$fromContainer->id], //只从这个储位扣减
                    null,
                    $isCheckBackLogWhenTransfer,
                );
            }
            foreach ($recommendContainers as $container) {
                $recommend = new WarehouseStocktakeRecommendStorageLog([
                    'source_type' => WarehouseStocktakeRecommendStorageLog::SOURCE_TYPE_TRANSFER,
                    'source_id' => $task->id,
                    'warehouse_id' => $warehouseId,
                    'commodity_id' => $commodityId,
                    'container_id' => $container['container_id'],
                    'storage_area' => $container['storage_area'],
                    'warehouses_storages_id' => $container['id'],
                    'maxcount' => $container['maxcount'] ?? 0,
                    'can_count' => $container['maxcount'] ?? 0,
                    'user_id' => $user->id,
                ]);
                $recommend->save();
            }
            $task['containers'] = $recommendContainers;
        });
        return $task;
    }

    /**
     * 获取已有补货任务的同时，检查是否有（机器人/人工）互斥任务
     */
    public static function getTaskAndCheckIfMutax($commodity, $sourceType, $sourceId = null)
    {
        $query = static::query()
            ->where('commodity_id', $commodity->id)
            ->whereNotIn('status', [static::STATUS_FINISHED, static::STATUS_REJECTED, static::STATUS_CANCELED]);
        if ($sourceId) {
            $query->where('source_id', $sourceId);
        }
        $checkList = [
            // 小包 人工补货任务类型 => 机器人补货任务类型
            static::SOURCE_RACK_COMMODITIES_TRANSFER => static::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER,
            static::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER => static::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
            // 大宗 人工补货任务类型 => 机器人补货任务类型
            static::SOURCE_BULK_RACK_COMMODITIES_TRANSFER => static::SOURCE_BULK_ROBOT_RACK_COMMODITIES_TRANSFER,
            static::SOURCE_BULK_OUTBOUND_RACK_COMMODITIES_TRANSFER => static::SOURCE_BULK_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
        ];
        foreach ($checkList as $manual => $robot) {
            if ($sourceType == $manual && $query->clone()->where('source_type', $robot)->exists()) {
                throw new LogicException(Helper::trans("warehouse-storage-task.get-task-and-check-if-mutax.robot-task-exists", [
                    'barCode' => $commodity->barCode
                ]));
            }
            if ($sourceType == $robot && $query->clone()->where('source_type', $manual)->exists()) {
                throw new LogicException(Helper::trans("warehouse-storage-task.get-task-and-check-if-mutax.manual-task-exists", [
                    'barCode' => $commodity->barCode
                ]));
            }
        }
        return $query->where('source_type', $sourceType)->first();
    }

    public static function generate($commodityId, $count, $warehouseId, $sourceId, $source, $start = true)
    {
        // 如果创建任务的时候直接进行start操作那么查看当前是否是在扣费时段，如果是直接进行报错
        if ($start) {
            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
        }
        $task = null;
        DB::transaction(function () use ($start, $source, $sourceId, $commodityId, $count, $warehouseId, &$task) {
            try {
                $user = auth('admin')->user() ?
                    auth('admin')->user() : Auth::guard('web')->user();
                $task = new static([
                    'source_type' => $source,
                    'source_id' => $sourceId,
                    'commodity_id' => $commodityId,
                    'warehouse_id' => $warehouseId,
                    'count' => $count,
                    'user_id' => $user ? $user->id : Commodity::find($commodityId)->user_id,
                ]);
                $task->save();
                if ($start) {
                    $task->runEvent('start');
                }
            } catch (\Exception $exception) {
                throw new LogicException(Helper::trans("exceptions.common.message", [
                    'message' => $exception->getMessage()
                ]));
            }
        });
        return $task;
    }

    public function cancel()
    {
        \DB::transaction(function () {
            $backlogs = $this->backLogs();
            foreach ($backlogs as $backlog) {
                $backlog->runEvent('cancel');
            }
        });

        // 如果是取消大转小，小转大，发送一个站内信
        // 大转小
        if (in_array($this->source_type, [self::SOURCE_BULK_COMMODITY_CHANGE_TYPE, self::SOURCE_COMMODITIES_CHANGE_TYPE, self::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE])) {
            $commodity = Commodity::find($this->commodity_id);
            // 站内信
            MessageHelper::sendMessage('client_commodity_change_type', $commodity->user_id, [
                'type' => self::getChangeTypeName($this->source_type),
                'status' => '已取消', // @codingStandardsIgnoreLine
                'warehouse' => Warehouse::find($this->warehouse_id)->code,
                'sku' => $commodity->SKU,
                'barCode' => $commodity->barCode,
                'count' => $this->count,
            ], 'user');
        }
    }

    public function reject()
    {
        // 因为还未生成下架方案，所以这里应该不用做什么
        // 会由 statemachine 把状态变更为 reject 即可
    }

    /**
     * start 的时候，生成下架方案
     */
    public function startGenerateBackLog()
    {
        \DB::transaction(function () {
            if ($this->status == self::STATUS_STARTING) {
                return;
            }
            // @cjm 2024-06-22 大转小时，大宗商品下架需要生成下架方案，但是这个 putAwayCommoditySource 方法在其他地方也有调用
            // 不能直接改造这个方法，所以从 putAwayCommoditySource 中排除「大转小」类型
            $putAwayCommoditySource = array_filter(self::putAwayCommoditySource(), function ($value) {
                return $value != self::SOURCE_BULK_COMMODITY_CHANGE_TYPE;
            });

            if (!in_array($this->source_type, $putAwayCommoditySource)) {
                WarehouseStorageCommodityBacklog::generate(
                    $this->commodity_id,
                    $this->warehouse_id,
                    $this->count,
                    $this->id,
                    $this->source_type
                );
            }
        });
    }

    public function startGenerateShelvesData()
    {
        //大转小或小转大都需要进行储位推荐
        $data = [];
        $putAwayCommoditySource = self::putAwayCommoditySource();
        $putAwayBulkCommoditySource = self::putAwayBulkCommoditySource();
        if (!in_array($this->source_type, array_merge($putAwayCommoditySource, $putAwayBulkCommoditySource))) {
            return;
        }
        if (in_array($this->source_type, $putAwayCommoditySource)) {
            //大转小 大宗下架：大宗下架方案,小包上架：小包储位推荐
            /** @var Commodity $bulkCommodity */
            $bulkCommodity = Commodity::query()->where('id', $this->commodity_id)->first();
            $commodity = Commodity::query()->where('SKU', $bulkCommodity->SKU)->first();
            if ($commodity == null) {
                throw new LogicException(Helper::trans("warehouse-storage-task.start-generate-shelves-data.bulk-not-found"));
            } else {
                $commodityId = $commodity->id;
            }
            //小包储位推荐
            $shelvesManager = new ShelvesManager('commodity', $commodityId, $this->warehouse_id, $this->count, ShelvesManager::SOURCE_TYPE_BULK_COMMODITY, $this->id);
            $shelvesManager->commodity = $commodity;
            $data['shelvesStorageInfo'] = $shelvesManager->shelvesStorageInfo();
        } elseif (in_array($this->source_type, $putAwayBulkCommoditySource)) {
            //小转大，小包下架：小包下架方案，大宗上架：大宗储位推荐
            $commodity = Commodity::query()->where('id', $this->commodity_id)->first();
            $bulkCommodity = Commodity::query()->where('SKU', $commodity->SKU)->first();
            //由于现在是申请时就创建好转换产品，所以对应产品肯定是存在的
            if ($commodity == null || $bulkCommodity == null) {
                throw new LogicException(Helper::trans("warehouse-storage-task.start-generate-shelves-data.common-not-found"));
            }
            $commodityId = $bulkCommodity->id;
            //大宗储位推荐
            $shelvesManager = new ShelvesManager('bulk_commodity', $commodityId, $this->warehouse_id, $this->count, ShelvesManager::SOURCE_TYPE_WAREHOUSE_COMMODITY, $this->id);
            $shelvesManager->commodity = $bulkCommodity;
            $data['shelvesStorageInfo'] = $shelvesManager->shelvesStorageInfo();
        }
        $data['bulkStorage'] = [];
        $this->setShelvesData($data);
    }


    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function commodity()
    {
        return $this->belongsTo(Commodity::class)->withTrashed();
    }

    public function bulkCommodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id')->withTrashed();
    }

    public static function getChangeTypeName($type)
    {
        $name = '';
        if ($type == self::SOURCE_BULK_COMMODITY_CHANGE_TYPE) {
            $name = '(大宗货物) 大转小';// @codingStandardsIgnoreLine
        } elseif ($type == self::SOURCE_COMMODITIES_CHANGE_TYPE) {
            $name = '小转大'; // @codingStandardsIgnoreLine
        } elseif ($type == self::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE) {
            $name = '(退仓货物) 大转小'; // @codingStandardsIgnoreLine
        }
        return $name;
    }

    /**
     * @param $commodityId
     * @param $warehouseId
     * @param $sourceType
     * @return void
     * @throws LogicException
     * 确保当前商品在当前仓库，没有待出库的任务
     * 转移(同区/跨区)时，调用到
     */
    public static function notBacklogWhenTransfer($commodityId, $warehouseId, $sourceType): void
    {
        $sourceType = [
            WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
            WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER,
            WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER,
            WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER,
        ];
        $existTask = WarehouseStorageTask::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $warehouseId,
            'status' => [WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT],
        ])->whereNotIn('source_type', $sourceType)->get();
        $existBackLog = WarehouseStorageCommodityBacklog::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $warehouseId,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER
        ])->get();
        $messageArr = [];
        if ($existTask->isNotEmpty()) {
            $commodity = $existTask->first()->commodity;
            $messageArr[] = ".商品：{$commodity->barCode} 有未完成的待办任务，请完成后再操作";
        }
        if ($existBackLog->isNotEmpty()) {
            $outboundOrderClass = OutboundOrder::class;
            $orderIds = $outboundOrderClass::select('orderId')
                ->whereIn('id', $existBackLog->pluck('source_id'))->pluck('orderId')
                ->implode(", ");
            $messageArr[] = ".商品：{$existBackLog->first()->commodity->barCode} 已经被 {$orderIds} 锁定，请先完成这些订单";
        }
        if (!empty($messageArr)) {
            $message = '';
            foreach ($messageArr as $key => $value) {
                $message .= ($key + 1) . $value . "\n";
            }
            throw new LogicException(Helper::trans("exceptions.common.message", ['message' => $message]));
        }
    }

    /**
     * 转移时，生成转移记录
     */
    public function createTransferLog($fromContainer, $targetContainer, $batch, $count)
    {
        $transferLog = new WarehouseStorageTransferLogs([
            'from_warehouses_storages_id' => $fromContainer->id,
            'to_warehouses_storages_id' => $targetContainer->id,
            'from_container_id' => $fromContainer->container_id,
            'to_container_id' => $targetContainer->container_id,
            'from_storage_area' => $fromContainer->storage_area,
            'to_storage_area' => $targetContainer->storage_area,
            'warehouse_id' => $this->warehouse_id,
            'commodity_id' => $this->commodity_id,
            'count' => $count,
            'batch_id' => $batch->id,
            'user_id' => $batch->user_id,
            'source' => $this->source_type,
            'source_id' => $this->id,
        ]);
        $transferLog->save();
    }

    public function getOrderAreaAttribute()
    {
        if (!in_array($this->source_type, [WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER, WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER])) {
            return null;
        }
        return Commodity::getOutboundAreaStatic($this->commodity_id, $this->warehouse_id);
    }

    public function getFromContainerAttribute()
    {
        if (!in_array($this->source_type, [WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER, WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER])) {
            return null;
        }
        return WarehouseStorage::find($this->log->meta['from_container_id']);
    }

    public function getAreaMustRackAttribute()
    {
        if ($this->source_type !== WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER) {
            return false;
        }
        $from = WarehouseStorage::find($this->log->meta['from_container_id']);
        //密集区往流通区转，发货区域必须改为流通区
        if ($from->storage_area == Warehouse::AREA_STACK) {
            return true;
        }
        return false;
    }

    public function getAreaCanStackAttribute()
    {
        if ($this->source_type !== WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER) {
            return false;
        }
        $from = WarehouseStorage::find($this->log->meta['from_container_id']);
        // 流通区往密集区转，在全部转移的情况下，可以修改发货区域为密集区
        if ($from->storage_area == Warehouse::AREA_RACK || $from->getTotalMountedCountAttribute() == $this->count) {
            return true;
        }
        return false;
    }

    /**
     * @return bool
     * 只有大转小，小转大，退仓转小，才能取消
     * 只有在草稿、进行中，才能取消
     * */
    public function getCanCancelAttribute()
    {
        if (
            !in_array($this->source_type, [
                WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
                WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
                WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
                WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
                WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
                WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER,
                WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER
            ])
        ) {
            return false;
        }
        if (!in_array($this->status, [WarehouseStorageTask::STATUS_DRAFT, WarehouseStorageTask::STATUS_STARTING])) {
            return false;
        }
        return true;
    }


    /**
     * 小转大、大转小时，需要获得目标条码
     */
    public function getTargetBarcodeAttribute()
    {
        if (
            !in_array($this->source_type, [
                self::SOURCE_COMMODITIES_CHANGE_TYPE,
                self::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
                self::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
            ])
        ) {
            return '-';
        }
        if ($this->source_type == self::SOURCE_COMMODITIES_CHANGE_TYPE) {
            return isset($this->log) && isset($this->log->meta['new_barCode']) ? $this->log->meta['new_barCode'] : '-';
        }

        // 大转小，先看 log 里面有没有，如果没有再看能不能找到对应SKU的小包产品， 如果找不到返回 -
        if (
            in_array($this->source_type, [
                self::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
                self::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE
            ])
        ) {
            if ($this->log != null && $this->log->meta && isset($this->log->meta['new_barCode'])) {
                return $this->log->meta['new_barCode'];
            }
            if ($this->bulkCommodity == null) {
                return '-';
            }
            $commonCommodity = Commodity::query()->where('SKU', $this->bulkCommodity->SKU)->first();
            if ($this->bulkCommodity != null && $commonCommodity) {
                return $commonCommodity->barCode;
            }
        }
        return '-';
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
    }
}
